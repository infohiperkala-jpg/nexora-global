<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\InventoryAdjustmentRequest;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Inventory\InventoryAdjustmentApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryAdjustmentApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::create([
            'name' => 'Adjustment Vendor',
            'email' => 'adjustment-'.Str::lower(Str::random(8)).'@example.test',
            'password' => Hash::make('A-Strong-Test-Password-123'),
        ]);
        $profile = VendorProfile::create([
            'user_id' => $user->id,
            'business_name' => 'Adjustment Vendor Ltd',
            'verification_status' => 'approved',
        ]);
        $store = Store::create([
            'vendor_profile_id' => $profile->id,
            'name' => 'Adjustment Store',
            'slug' => 'adjustment-'.Str::lower(Str::random(8)),
            'status' => 'active',
        ]);
        $product = Product::create([
            'store_id' => $store->id,
            'name' => 'Adjustment Product',
            'slug' => 'adjustment-'.Str::lower(Str::random(8)),
            'product_type' => 'physical',
            'condition' => 'new',
            'stock_quantity' => 10,
            'track_inventory' => true,
            'status' => 'active',
            'visibility' => 'public',
            'published_at' => now(),
        ]);
        $warehouse = Warehouse::create([
            'store_id' => $store->id,
            'code' => 'ADJ-'.Str::upper(Str::random(5)),
            'name' => 'Adjustment Warehouse',
            'is_default' => true,
            'is_active' => true,
            'timezone' => 'UTC',
        ]);
        $stock = WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'stock_key' => 'product:'.$product->id,
            'quantity' => 5,
            'reserved_quantity' => 1,
            'quarantined_quantity' => 1,
        ]);
        $request = InventoryAdjustmentRequest::create([
            'store_id' => $store->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'expected_quantity' => 5,
            'requested_quantity' => 7,
            'reason' => 'Physical count verified against signed warehouse sheet.',
            'status' => 'pending',
            'requested_by' => $user->id,
        ]);

        return compact('user', 'store', 'product', 'warehouse', 'stock', 'request');
    }

    public function test_approval_updates_global_and_warehouse_balances_and_both_ledgers(): void
    {
        $data = $this->fixture();

        app(InventoryAdjustmentApprovalService::class)->approve($data['request'], $data['user']->id, 'Evidence reviewed.');

        $this->assertSame(12, (int) $data['product']->fresh()->stock_quantity);
        $this->assertSame(7, (int) $data['stock']->fresh()->quantity);
        $this->assertSame(1, (int) $data['stock']->fresh()->reserved_quantity);
        $this->assertSame(1, (int) $data['stock']->fresh()->quarantined_quantity);
        $this->assertSame('applied', $data['request']->fresh()->status);
        $this->assertDatabaseHas('warehouse_stock_movements', [
            'movement_type' => 'approved_adjustment',
            'quantity_change' => 2,
            'quantity_before' => 5,
            'quantity_after' => 7,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'movement_type' => 'approved_adjustment',
            'quantity_change' => 2,
            'quantity_before' => 10,
            'quantity_after' => 12,
            'reference_id' => $data['request']->id,
        ]);
    }

    public function test_rejection_does_not_change_any_stock_balance(): void
    {
        $data = $this->fixture();

        app(InventoryAdjustmentApprovalService::class)->reject($data['request'], $data['user']->id, 'The evidence does not support the count.');

        $this->assertSame(10, (int) $data['product']->fresh()->stock_quantity);
        $this->assertSame(5, (int) $data['stock']->fresh()->quantity);
        $this->assertSame('rejected', $data['request']->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('warehouse_stock_movements', 0);
    }

    public function test_stale_stock_snapshot_cannot_be_approved(): void
    {
        $data = $this->fixture();
        $data['stock']->forceFill(['quantity' => 6])->save();

        try {
            app(InventoryAdjustmentApprovalService::class)->approve($data['request'], $data['user']->id);
            $this->fail('A stale request should not be applied.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('request', $exception->errors());
        }

        $this->assertSame(10, (int) $data['product']->fresh()->stock_quantity);
        $this->assertSame('pending', $data['request']->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
