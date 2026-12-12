<?php

namespace Tests\Feature;

use App\Services\OnePassNotificationService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OnePassNotificationPayloadTest extends TestCase
{
    private function configureNotifications(string $appUrl): void
    {
        config([
            'app.url' => $appUrl,
            'services.onepass.base_url' => 'https://onepass.test',
            'services.onepass.notifications.enabled' => true,
            'services.onepass.notifications.access_token' => 'server-token',
            'services.onepass.notifications.category' => 'inventory',
        ]);
        Http::fake(['https://onepass.test/api/v1/notifications/send' => Http::response([], 201)]);
    }

    public function test_low_stock_alert_uses_current_notification_api_contract(): void
    {
        $this->configureNotifications('https://inventory.example.test');

        app(OnePassNotificationService::class)->sendLowStockAlert(
            ['id' => 'p1', 'sku' => 'SKU-1', 'name' => 'Widget', 'quantity' => 2, 'reorder_point' => 10],
            'user-9'
        );

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/v1/notifications/send')
            && $request['target_audience'] === 'user_id'
            && $request['target_id'] === 'user-9'
            && $request['category'] === 'inventory'
            && $request['priority'] === 'high'
            && $request['title'] === 'Low stock: Widget'
            && str_starts_with($request['action_url'] ?? '', 'https://'));
    }

    public function test_action_url_is_omitted_on_plain_http_installs(): void
    {
        $this->configureNotifications('http://localhost');

        app(OnePassNotificationService::class)->sendCriticalStockAlert(
            ['id' => 'p1', 'sku' => 'SKU-1', 'name' => 'Widget', 'quantity' => 1],
            5,
            'user-9'
        );

        Http::assertSent(fn (Request $request): bool => ($request['priority'] ?? null) === 'urgent'
            && ! array_key_exists('action_url', $request->data()));
    }
}
