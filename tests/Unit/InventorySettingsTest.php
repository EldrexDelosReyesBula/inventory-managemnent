<?php

namespace Tests\Unit;

use App\Services\InventorySettings;
use App\Models\Product;
use PHPUnit\Framework\TestCase;

class InventorySettingsTest extends TestCase
{
    public function test_workspace_threshold_is_used_for_default_products_and_custom_points_are_preserved(): void
    {
        $settings = new InventorySettings();

        $this->assertSame(15, $settings->reorderPoint([
            'reorder_point' => 10,
            'reorder_point_custom' => false,
        ], 15));
        $this->assertSame(7, $settings->reorderPoint([
            'reorder_point' => 7,
            'reorder_point_custom' => true,
        ], 15));
        $this->assertSame(7, $settings->reorderPoint(['reorder_point' => 7], 15));
    }

    public function test_critical_threshold_is_half_the_reorder_point_rounded_down(): void
    {
        $settings = new InventorySettings();

        $this->assertSame(5, $settings->criticalThreshold(10));
        $this->assertSame(4, $settings->criticalThreshold(9));
        $this->assertSame(1, $settings->criticalThreshold(1));
    }

    public function test_product_status_matches_warning_low_and_critical_boundaries(): void
    {
        $product = new Product();
        $product->forceFill([
            'reorder_point' => 10,
            'critical_stock_threshold' => 5,
        ]);

        $product->quantity = 20;
        $this->assertSame('Approaching Reorder', $product->status_label);
        $this->assertSame('badge-warning', $product->status_badge_class);

        $product->quantity = 10;
        $this->assertSame('Low Stock', $product->status_label);

        $product->quantity = 5;
        $this->assertSame('Insufficient Stock', $product->status_label);
        $this->assertSame('badge-danger', $product->status_badge_class);
    }
}
