<?php

namespace Tests\Unit;

use App\Services\OnePassOperatorService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OnePassOperatorServiceTest extends TestCase
{
    public function test_permissions_are_fetched_and_cached_for_seconds(): void
    {
        config(['services.onepass.base_url' => 'https://onepass.test']);
        Http::fake([
            'https://onepass.test/api/v1/operator-access*' => Http::response([
                'active' => true,
                'permissions' => ['inventory.read'],
            ], 200),
        ]);

        $service = app(OnePassOperatorService::class);

        $this->assertSame(['inventory.read'], $service->permissionsFor('user-token', 'user-1', 'store', 'main'));
        $this->assertSame(['inventory.read'], $service->permissionsFor('user-token', 'user-1', 'store', 'main'));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'resource_type=store')
            && $request->header('Authorization')[0] === 'Bearer user-token');
    }

    public function test_no_token_returns_no_permissions_without_calling_onepass(): void
    {
        Http::fake();

        $this->assertSame([], app(OnePassOperatorService::class)->permissionsFor(null, 'user-1'));
        $this->assertSame([], app(OnePassOperatorService::class)->permissionsFor('token', null));
        Http::assertNothingSent();
    }
}
