<?php

namespace App\Console\Commands;

use App\Services\FirestoreStore;
use App\Services\InventorySettings;
use App\Services\StockAutomationService;
use Illuminate\Console\Command;

/**
 * Scheduled stock automations.
 *   php artisan inventory:daily-digest
 *   php artisan inventory:auto-reorder
 *   php artisan inventory:stale-stock
 * Each is gated by its workspace setting (Settings → Automations).
 */
class RunStockAutomations extends Command
{
    protected $signature = 'inventory:run-automation {action : daily-digest|auto-reorder|stale-stock}';

    protected $description = 'Run a scheduled stock automation (daily digest, auto reorder, or stale-stock alert)';

    public function handle(FirestoreStore $firestore, InventorySettings $settings, StockAutomationService $automations): int
    {
        $action = (string) $this->argument('action');

        try {
            $result = match ($action) {
                'daily-digest' => $automations->dailyDigest($firestore, $settings),
                'auto-reorder' => $automations->autoReorder($firestore, $settings),
                'stale-stock' => $automations->staleStock($firestore, $settings),
                default => null,
            };
        } catch (\Throwable $e) {
            $this->error("Automation {$action} failed: {$e->getMessage()}");

            return self::FAILURE;
        }

        if ($result === null) {
            $this->error("Unknown automation [{$action}]. Use daily-digest, auto-reorder, or stale-stock.");

            return self::FAILURE;
        }

        $this->line("{$action}: {$result['status']} ".json_encode($result));

        return self::SUCCESS;
    }
}
