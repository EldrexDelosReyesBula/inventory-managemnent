<?php

namespace App\Providers;

use App\Services\OnePassOperatorService;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Effective OnePass Tool Operator permissions for the profile panel.
        // No-ops (empty list) unless the session holds a OnePass access token,
        // so anonymous/legacy sessions never trigger an outbound call.
        View::composer('partials.topbar', function ($view): void {
            $permissions = [];
            $session = session();
            $token = $session->get('onepass_access_token');
            $userId = $session->get('onepass_user.sub');
            if (is_string($token) && $token !== '' && is_string($userId) && $userId !== '') {
                $permissions = app(OnePassOperatorService::class)->permissionsFor($token, $userId);
            }
            $view->with('onepassOperatorPermissions', $permissions);
        });
    }
}
