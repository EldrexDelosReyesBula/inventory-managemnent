<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Aggregate inventory analytics for the OnePass Admin Dashboard / CardShell.
// Runs only when analytics are enabled and a service token is configured.
Schedule::command('onepass:push-analytics --health')
    ->everyFifteenMinutes()
    ->when(fn (): bool => (bool) config('services.onepass.analytics.enabled')
        && (bool) config('services.onepass.analytics.access_token'));

// Stock automations (each self-gates on its Settings → Automations toggle).
Schedule::command('inventory:run-automation daily-digest')->dailyAt('08:00');
Schedule::command('inventory:run-automation auto-reorder')->dailyAt('08:05');
Schedule::command('inventory:run-automation stale-stock')->weeklyOn(1, '08:10');
