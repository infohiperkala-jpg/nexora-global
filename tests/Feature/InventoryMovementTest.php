<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\Store;
use App\Models\User;
use App\Services\Inventory\InventoryMovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryMovementTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $stock = 10): Product
    {
        $user = User::query()->create(['name' => 'Inventory Vendor', 'email' => 'inventory-vendor@example.test', 'password' => 'secret-password']);
        $profile = \App\Models\VendorProfile::query()->create(['user_id' => $user->id, 'business_name' => 'Inventory Vendor', 'verification_status' => 'approved']);
        $store = Store::query()->create(['vendor_profile_id' => $profile->id, 'name' => 'Inventory Store', 'slug' => 'inventory-store', 'status' => 'active']);

        return Product::query()->create([
            'store_id' => $store->id, 'name' => 'Inventory Product', 'slug' => 'inventory-product',
            'product_type' => 'physical', 'condition' => 'new', 'stock_quantity' => $stock,
            'track_inventory' => true, 'status' => 'active', 'visibility' => 'public', 'published_at' => now(),
        ]);
    }

    public function test_opening_stock_is_recorded_with_before_and_after_snapshot(): void
    {
        $product = $this->product(10);
        $movement = app(InventoryMovementService::class)->recordOpening($product, 1);

        $this->assertSame(10, $movement->quantity_change);
        $this->assertSame(0, $movement->quantity_before);
        $this->assertSame(10, $movement->quantity_after);
    }

    public function test_manual_adjustment_updates_stock_and_records_signed_delta(): void
    {
        $product = $this->product(10);
        $movement = app(InventoryMovementService::class)->setStock($product, 7, 1, 'Cycle count correction');

        $this->assertSame(7, $product->fresh()->stock_quantity);
        $this->assertSame(-3, $movement->quantity_change);
        $this->assertSame(10, $movement->quantity_before);
        $this->assertSame(7, $movement->quantity_after);
    }

    public function test_multiple_manual_adjustments_are_preserved_as_separate_ledger_rows(): void
    {
        $product = $this->product(10);
        $service = app(InventoryMovementService::class);
        $service->setStock($product, 8, 1, 'First count');
        $service->setStock($product, 9, 1, 'Second count');

        $this->assertSame(9, $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_movements', ['movement_type' => 'manual_adjustment', 'quantity_change' => -2, 'note' => 'First count']);
        $this->assertDatabaseHas('inventory_movements', ['movement_type' => 'manual_adjustment', 'quantity_change' => 1, 'note' => 'Second count']);
    }

    public function test_order_reference_movement_is_idempotent(): void
    {
        $product = $this->product(10);
        $service = app(InventoryMovementService::class);
        $first = $service->move($product, -2, 'order_reserved', 'order_item', 55, 1);
        $second = $service->move($product, -2, 'order_reserved', 'order_item', 55, 1);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(8, $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('inventory_movements', 1);
    }


    public function test_manual_stock_adjustment_cannot_go_below_unreserved_warehouse_allocations(): void
    {
        $product = $this->product(10);
        $warehouse = Warehouse::query()->create([
            'store_id' => $product->store_id, 'code' => 'MAIN', 'name' => 'Main Warehouse',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
            'stock_key' => 'product:'.$product->id, 'quantity' => 8, 'reserved_quantity' => 3,
        ]);

        try {
            app(InventoryMovementService::class)->setStock($product, 4, 1, 'Invalid reduction');
            $this->fail('Expected warehouse allocation validation to reject the reduction.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stock_quantity', $exception->errors());
        }

        $this->assertSame(10, $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('inventory_movements', 0);
    }

    public function test_variant_stock_adjustment_respects_unreserved_warehouse_allocations(): void
    {
        $product = $this->product(10);
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id, 'sku' => 'INV-VAR', 'name' => 'Variant',
            'options' => ['size' => 'M'], 'stock_quantity' => 6, 'price_adjustment' => 0, 'is_active' => true,
        ]);
        $warehouse = Warehouse::query()->create([
            'store_id' => $product->store_id, 'code' => 'VAR', 'name' => 'Variant Warehouse',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
            'product_variant_id' => $variant->id, 'stock_key' => 'variant:'.$variant->id,
            'quantity' => 5, 'reserved_quantity' => 2,
        ]);

        try {
            app(InventoryMovementService::class)->setVariantStock($product, $variant, 2, 1, 'Invalid variant reduction');
            $this->fail('Expected variant warehouse allocation validation to reject the reduction.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stock_quantity', $exception->errors());
        }

        $this->assertSame(6, $variant->fresh()->stock_quantity);
        $this->assertSame(10, $product->fresh()->stock_quantity);
    }

    public function test_movement_cannot_make_stock_negative(): void
    {
        $product = $this->product(1);

        $this->expectException(ValidationException::class);
        app(InventoryMovementService::class)->move($product, -2, 'order_reserved', 'order_item', 99, 1);
    }
}
