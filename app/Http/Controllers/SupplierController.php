<?php

namespace App\Http\Controllers;

use App\Services\FirestoreStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request, InventoryController $inventory): View
    {
        return $inventory->renderView($request, 'suppliers');
    }

    public function store(Request $request, FirestoreStore $firestore): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'supplied_items' => ['required', 'string', 'max:500'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:50'],
        ]);
        if (collect($firestore->all('suppliers'))->contains(fn ($row) => strcasecmp($row['name'] ?? '', $data['name']) === 0)) {
            return back()->withInput()->withErrors(['name' => 'A supplier with this name already exists.']);
        }
        $data['created_at'] = now()->toISOString();
        $data['updated_at'] = $data['created_at'];
        $supplier = $firestore->create('suppliers', $data);

        return redirect()->route('suppliers.index')->with('success', "Supplier '{$supplier['name']}' added.");
    }

    public function update(Request $request, string $supplier, FirestoreStore $firestore): RedirectResponse
    {
        abort_unless($firestore->find('suppliers', $supplier), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'supplied_items' => ['required', 'string', 'max:500'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'owner_phone' => ['nullable', 'string', 'max:50'],
        ]);
        if (collect($firestore->all('suppliers'))->contains(fn ($row) => $row['id'] !== $supplier && strcasecmp($row['name'] ?? '', $data['name']) === 0)) {
            return back()->withInput()->withErrors(['name' => 'A supplier with this name already exists.']);
        }
        $data['updated_at'] = now()->toISOString();
        $updated = $firestore->update('suppliers', $supplier, $data);

        return redirect()->route('suppliers.index')->with('success', "Supplier '{$updated['name']}' updated.");
    }

    public function destroy(string $supplier, FirestoreStore $firestore): RedirectResponse
    {
        $current = $firestore->find('suppliers', $supplier);
        abort_unless($current, 404);
        $firestore->delete('suppliers', $supplier);

        return redirect()->route('suppliers.index')->with('success', "Supplier '{$current['name']}' removed.");
    }

    public function email(Request $request, FirestoreStore $firestore): RedirectResponse
    {
        $validated = $request->validate([
            'send_to_all' => ['required', 'boolean'],
            'supplier_ids' => ['required_unless:send_to_all,1', 'array', 'min:1', 'max:100'],
            'supplier_ids.*' => ['required', 'string', 'max:128'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $suppliers = collect($firestore->all('suppliers'))
            ->filter(fn (array $supplier) => ! empty($supplier['email']));
        if ($validated['send_to_all'] && $suppliers->count() > 100) {
            return back()->withInput()->withErrors(['send_to_all' => 'Email no more than 100 suppliers in one campaign.']);
        }
        if (! $validated['send_to_all']) {
            $selectedIds = array_unique($validated['supplier_ids'] ?? []);
            $suppliers = $suppliers->whereIn('id', $selectedIds);
            if ($suppliers->count() !== count($selectedIds)) {
                return back()->withInput()->withErrors(['supplier_ids' => 'One or more selected suppliers are no longer available.']);
            }
        }

        if ($suppliers->isEmpty()) {
            return back()->withInput()->withErrors(['supplier_ids' => 'There are no suppliers with an email address to contact.']);
        }
        if ($mailError = $this->mailConfigurationError()) {
            return back()->withInput()->withErrors(['email' => $mailError]);
        }

        // Replies go to the signed-in ICS member (their OnePass-verified
        // account email), while the From address stays the provider-verified
        // app sender — providers reject mail forged From a personal domain
        // they cannot verify (SPF/DKIM), so From cannot be the member's mail.
        $member = $request->session()->get('onepass_user', []);
        $memberEmail = is_array($member) ? trim((string) ($member['email'] ?? '')) : '';
        $memberName = is_array($member) && ($member['name'] ?? '') !== '' ? $member['name'] : null;
        $replyToMember = $memberEmail !== '' && filter_var($memberEmail, FILTER_VALIDATE_EMAIL);

        $sent = 0;
        $failed = 0;
        foreach ($suppliers as $supplier) {
            try {
                Mail::raw($validated['body'], function ($message) use ($supplier, $validated, $replyToMember, $memberEmail, $memberName): void {
                    $message->to($supplier['email'], $supplier['name'] ?? null)
                        ->subject($validated['subject']);
                    if ($replyToMember) {
                        $message->replyTo($memberEmail, $memberName);
                    }
                });
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $message = "Email sent to {$sent} supplier(s).";
        if ($failed > 0) {
            return redirect()->route('suppliers.index')
                ->with('error', "{$message} {$failed} email(s) could not be sent; check the mail configuration and logs.");
        }

        return redirect()->route('suppliers.index')->with('success', $message);
    }

    /**
     * Why supplier email cannot be delivered yet, or null when it can.
     *
     * Supplier campaigns use a real Laravel mail transport (SMTP / Resend /
     * Postmark / SES) — not OnePass `notification.send`, which only pushes
     * in-OnePass notifications to signed-in members. A transport counts as
     * configured only when its credentials are present AND the global From
     * address is a real, provider-verified sender (not the hello@example.com
     * placeholder every provider would reject).
     */
    private function mailConfigurationError(): ?string
    {
        $mailer = (string) config('mail.default', '');

        if (in_array($mailer, ['', 'log', 'array'], true)) {
            return 'Configure a delivery mailer (SMTP, SES, Postmark, or Resend) before sending supplier emails.';
        }
        if ($mailer === 'resend' && empty(config('services.resend.key'))) {
            return 'Set RESEND_API_KEY in the server environment before sending supplier emails.';
        }
        if ($mailer === 'postmark' && empty(config('services.postmark.key'))) {
            return 'Set POSTMARK_API_KEY in the server environment before sending supplier emails.';
        }
        if (in_array($mailer, ['ses', 'ses-v2'], true)
            && (empty(config('services.ses.key')) || empty(config('services.ses.secret')))) {
            return 'Set AWS_ACCESS_KEY_ID and AWS_SECRET_ACCESS_KEY in the server environment before sending supplier emails.';
        }
        if ($mailer === 'smtp' && empty(config('mail.mailers.smtp.host'))) {
            return 'Set MAIL_HOST (and MAIL_USERNAME / MAIL_PASSWORD) in the server environment before sending supplier emails.';
        }

        $fromAddress = trim((string) config('mail.from.address', ''));
        $fromDomain = strtolower((string) substr(strrchr($fromAddress, '@') ?: '', 1));
        if ($fromAddress === ''
            || ! filter_var($fromAddress, FILTER_VALIDATE_EMAIL)
            || in_array($fromDomain, ['example.com', 'example.net', 'example.org', 'example.test', 'localhost'], true)) {
            return 'Set MAIL_FROM_ADDRESS to a sender address verified with your mail provider (verify your sending domain via SPF/DKIM first); the current value "'.($fromAddress ?: 'not set').'" is a placeholder that real providers reject.';
        }

        return null;
    }
}
