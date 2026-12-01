<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function vendorFixture(int $stock = 12): array
    {
        $user = User::query()->create(['name' => 'Warehouse Vendor', 'email' => 'warehouse-vendor@example.test', 'password' => 'secret-password']);
        $user->roles()->attach(Role::query()->where('slug', 'vendor')->value('id'));
        $profile = VendorProfile::query()->create(['user_id' => $user->id, 'business_name' => 'Warehouse Vendor', 'verification_status' => 'approved']);
        $store = Store::query()->create(['vendor_profile_id' => $profile->id, 'name' => 'Warehouse Store', 'slug' => 'warehouse-store', 'status' => 'active']);
        $product = $store->products()->create([
            'name' => 'Warehouse Item', 'slug' => 'warehouse-item', 'sku' => 'WH-ITEM',
            'product_type' => 'physical', 'condition' => 'new', 'stock_quantity' => $stock,
            'track_inventory' => true, 'status' => 'active', 'visibility' => 'public', 'published_at' => now(),
        ]);
        $source = Warehouse::query()->create(['store_id' => $store->id, 'code' => 'MAIN', 'name' => 'Main Warehouse', 'is_default' => true, 'is_active' => true, 'timezone' => 'UTC']);
        $destination = Warehouse::query()->create(['store_id' => $store->id, 'code' => 'NORTH', 'name' => 'North Warehouse', 'is_active' => true, 'timezone' => 'UTC']);

        return [$user, $store, $product, $source, $destination];
    }

    public function test_vendor_can_allocate_stock_and_transfer_it_between_warehouses(): void
    {
        [$user, $store, $product, $source, $destination] = $this->vendorFixture();

        $this->actingAs($user)->post(route('vendor.warehouses.stock'), [
            'warehouse_id' => $source->id,
            'product_id' => $product->id,
            'quantity' => 9,
            'note' => 'Initial physical count',
        ])->assertRedirect();

        $this->post(route('vendor.warehouses.stock'), [
            'warehouse_id' => $destination->id,
            'product_id' => $product->id,
            'quantity' => 4,
            'note' => 'Second location count',
        ])->assertSessionHasErrors('quantity');

        $this->post(route('vendor.warehouses.transfers.store'), [
            'source_warehouse_id' => $source->id,
            'destination_warehouse_id' => $destination->id,
            'reference' => 'TR-1001',
            'lines' => [['product_id' => $product->id, 'quantity' => 3]],
        ])->assertRedirect();

        $transfer = \App\Models\WarehouseTransfer::query()->where('reference', 'TR-1001')->firstOrFail();
        $this->post(route('vendor.warehouses.transfers.dispatch', $transfer))->assertRedirect();

        $this->assertSame(6, $source->stocks()->value('quantity'));
        $this->assertSame(0, (int) $destination->stocks()->value('quantity'));
        $this->assertSame('in_transit', $transfer->fresh()->status);

        $this->post(route('vendor.warehouses.transfers.receive', $transfer))->assertRedirect();

        $this->assertSame(6, $source->stocks()->value('quantity'));
        $this->assertSame(3, $destination->stocks()->value('quantity'));
        $this->assertSame('received', $transfer->fresh()->status);
        $this->assertSame(12, $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('warehouse_stock_movements', 2);
    }

    public function test_transfer_cannot_be_dispatched_when_source_stock_is_insufficient(): void
    {
        [$user, $store, $product, $source, $destination] = $this->vendorFixture(5);
        $this->actingAs($user)->post(route('vendor.warehouses.stock'), [
            'warehouse_id' => $source->id, 'product_id' => $product->id,
            'quantity' => 2, 'note' => 'Count',
        ])->assertRedirect();

        $this->post(route('vendor.warehouses.transfers.store'), [
            'source_warehouse_id' => $source->id, 'destination_warehouse_id' => $destination->id,
            'reference' => 'TR-1002', 'lines' => [['product_id' => $product->id, 'quantity' => 3]],
        ])->assertRedirect();

        $transfer = \App\Models\WarehouseTransfer::query()->where('reference', 'TR-1002')->firstOrFail();
        $this->post(route('vendor.warehouses.transfers.dispatch', $transfer))->assertSessionHasErrors('transfer');
        $this->assertSame('draft', $transfer->fresh()->status);
        $this->assertSame(2, $source->stocks()->value('quantity'));
    }

    public function test_transfer_cannot_be_received_before_dispatch_or_twice(): void
    {
        [$user, $store, $product, $source, $destination] = $this->vendorFixture(5);
        $this->actingAs($user)->post(route('vendor.warehouses.transfers.store'), [
            'source_warehouse_id' => $source->id, 'destination_warehouse_id' => $destination->id,
            'reference' => 'TR-1003', 'lines' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertRedirect();

        $transfer = \App\Models\WarehouseTransfer::query()->where('reference', 'TR-1003')->firstOrFail();
        $this->post(route('vendor.warehouses.transfers.receive', $transfer))->assertSessionHasErrors('transfer');
        $this->assertSame('draft', $transfer->fresh()->status);
    }
}
