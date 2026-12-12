<?php

namespace App\Console\Commands;

use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use App\Services\OnePassAnalyticsService;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Push aggregate inventory metrics/health to the OnePass Admin Dashboard
 * and (with --register-card) register the CardShell card.
 * Scheduled every fifteen minutes; see routes/console.php.
 */
class PushOnePassAnalytics extends Command
{
    protected $signature = 'onepass:push-analytics
                            {--health : Push a health snapshot instead of (plus) full analytics}
                            {--register-card : Also register/refresh the inventory-overview CardShell card}
                            {--force : Push even when ONEPASS_ANALYTICS_ENABLED is off}';

    protected $description = 'Push aggregate inventory analytics/health metrics to OnePass (Admin Dashboard + CardShell)';

    public function handle(FirestoreStore $firestore, InventorySettings $settings, OnePassAnalyticsService $onepass): int
    {
        $force = (bool) $this->option('force');
        $failed = false;

        $results = [
            'analytics' => $onepass->pushAnalytics($firestore, $settings, $force),
        ];

        if ($this->option('health')) {
            $results['health'] = $onepass->pushHealth($firestore, $force);
        }

        if ($this->option('register-card')) {
            $results['cardshell'] = $onepass->registerCard($force);
        }

        foreach ($results as $name => $result) {
            $detail = $result['reason'] ?? ($result['http_status'] ?? '');
            $this->line(sprintf('%-10s %s %s', $name, $result['status'], $detail), $result['status'] === 'failed' ? OutputInterface::OUTPUT_NORMAL : null);
            if ($result['status'] === 'failed') {
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
