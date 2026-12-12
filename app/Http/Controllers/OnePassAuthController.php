<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use App\Services\OnePassAccessGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OnePassAuthController extends Controller
{
    public function login(Request $request): View|RedirectResponse
    {
        if ($request->session()->has('onepass_user')) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function redirect(Request $request): RedirectResponse
    {
        $clientId = config('services.onepass.client_id');
        if (! $clientId || ! config('services.onepass.redirect_uri')) {
            return redirect()->route('login')->with('error', 'OnePass sign-in is not configured yet.');
        }

        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $state = Str::random(48);
        $request->session()->put('onepass_oauth', compact('verifier', 'state'));

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => config('services.onepass.redirect_uri'),
            'response_type' => 'code',
            'scope' => config('services.onepass.scopes'),
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ]);

        return redirect()->away(config('services.onepass.base_url').'/oauth/authorize?'.$query);
    }

    public function callback(Request $request): RedirectResponse
    {
        $oauth = $request->session()->pull('onepass_oauth');
        if (! is_array($oauth) || ! hash_equals($oauth['state'] ?? '', (string) $request->query('state')) || ! $request->query('code')) {
            return redirect()->route('login')->with('error', 'The OnePass sign-in could not be verified. Please try again.');
        }

        try {
            $base = config('services.onepass.base_url');
            $tokens = Http::asForm()->acceptJson()->timeout(20)->post($base.'/oauth/token', [
                'grant_type' => 'authorization_code',
                'code' => $request->query('code'),
                'redirect_uri' => config('services.onepass.redirect_uri'),
                'code_verifier' => $oauth['verifier'],
                'client_id' => config('services.onepass.client_id'),
                'client_secret' => config('services.onepass.client_secret'),
            ])->throw()->json();

            $profile = Http::withToken($tokens['access_token'] ?? '')->acceptJson()->timeout(20)
                ->get($base.'/oauth/userinfo')->throw()->json();

            if (empty($profile['sub'])) {
                throw new \RuntimeException('OnePass returned no subject identifier.');
            }

            $request->session()->regenerate();
            // Server-side only (never rendered): used for operator-access checks.
            $request->session()->put('onepass_access_token', $tokens['access_token'] ?? null);
            // A fresh sign-in means the user (re-)consented; clear any webhook revocation.
            try {
                app(OnePassAccessGuard::class)->clearUser([(string) $profile['sub']]);
            } catch (\Throwable) {
                // Revocation cache unavailable — sign-in must not fail because of it.
            }
            $request->session()->put('onepass_user', [
                'sub' => (string) $profile['sub'],
                'name' => $profile['name'] ?? $profile['nickname'] ?? 'ICS member',
                'email' => $profile['email'] ?? '',
                'picture' => $this->profilePicture($profile['picture'] ?? $profile['photo_url'] ?? null),
            ]);
            $request->session()->put('admin_name', $profile['name'] ?? $profile['nickname'] ?? 'ICS member');
            $request->session()->put('admin_email', $profile['email'] ?? '');

            // Remember this member (sub + display name only, no email) so
            // critical stock alerts can be pushed to ALL app members, not
            // just the user who happened to trigger the crossing. Best
            // effort: a directory hiccup must never block sign-in.
            try {
                $firestore = app(FirestoreStore::class);
                $memberId = hash('sha256', (string) $profile['sub']);
                $seenAt = now()->toISOString();
                $memberName = $profile['name'] ?? $profile['nickname'] ?? 'ICS member';
                if ($firestore->find('members', $memberId)) {
                    $firestore->update('members', $memberId, [
                        'sub' => (string) $profile['sub'],
                        'name' => $memberName,
                        'last_seen_at' => $seenAt,
                        'updated_at' => $seenAt,
                    ]);
                } else {
                    $firestore->create('members', [
                        'sub' => (string) $profile['sub'],
                        'name' => $memberName,
                        'last_seen_at' => $seenAt,
                        'created_at' => $seenAt,
                        'updated_at' => $seenAt,
                    ], $memberId);
                }
            } catch (\Throwable $exception) {
                report($exception);
            }

            return redirect()->intended(route('dashboard'));
        } catch (\Throwable $exception) {
            logger()->warning('OnePass sign-in could not be completed.');

            return redirect()->route('login')->with('error', 'OnePass sign-in could not be completed. Please try again.');
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'You have been signed out.');
    }

    private function profilePicture(mixed $picture): ?string
    {
        if (! is_string($picture) || ! filter_var($picture, FILTER_VALIDATE_URL)) {
            return null;
        }

        return parse_url($picture, PHP_URL_SCHEME) === 'https' ? $picture : null;
    }
}
