<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Inventory\InventoryReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_reports_variant_aggregate_warehouse_reservation_and_movement_differences_without_mutating_stock(): void
    {
        $seller = User::create([
            'name' => 'Audit Seller',
            'email' => 'audit-seller@example.test',
            'password' => Hash::make('A-Strong-Test-Password-123'),
        ]);
        $profile = VendorProfile::create([
            'user_id' => $seller->id,
            'business_name' => 'Audit Seller Ltd',
            'verification_status' => 'approved',
        ]);
        $store = Store::create([
            'vendor_profile_id' => $profile->id,
            'name' => 'Audit Store',
            'slug' => 'audit-store-'.Str::lower(Str::random(6)),
            'status' => 'active',
        ]);
        $product = Product::create([
            'store_id' => $store->id,
            'name' => 'Audit Product',
            'slug' => 'audit-product-'.Str::lower(Str::random(6)),
            'product_type' => 'physical',
            'condition' => 'new',
            'stock_quantity' => 4,
            'track_inventory' => true,
            'status' => 'active',
            'visibility' => 'public',
            'published_at' => now(),
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'AUDIT-'.Str::upper(Str::random(5)),
            'name' => 'Blue / M',
            'options' => ['color' => 'Blue', 'size' => 'M'],
            'stock_quantity' => 2,
            'price_adjustment' => 0,
            'is_active' => true,
        ]);
        $warehouse = Warehouse::create([
            'store_id' => $store->id,
            'code' => 'AUD-'.Str::upper(Str::random(5)),
            'name' => 'Audit Warehouse',
            'is_default' => true,
            'is_active' => true,
            'timezone' => 'UTC',
        ]);
        $stock = WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'stock_key' => 'variant:'.$variant->id,
            'quantity' => 3,
            'reserved_quantity' => 1,
            'quarantined_quantity' => 0,
        ]);
        InventoryMovement::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'movement_type' => 'opening',
            'quantity_change' => 1,
            'quantity_before' => 0,
            'quantity_after' => 1,
            'reference_type' => 'test',
            'reference_id' => 1,
            'actor_user_id' => $seller->id,
            'note' => 'Deliberately stale balance for audit test.',
        ]);

        $report = app(InventoryReconciliationService::class)->audit();
        $codes = collect($report['items'])->pluck('code');

        $this->assertTrue($codes->contains('product_variant_total'));
        $this->assertTrue($codes->contains('warehouse_global_balance'));
        $this->assertTrue($codes->contains('reservation_mismatch'));
        $this->assertTrue($codes->contains('movement_ledger_mismatch'));
        $this->assertSame(4, $product->fresh()->stock_quantity);
        $this->assertSame(2, $variant->fresh()->stock_quantity);
        $this->assertSame(3, (int) $stock->fresh()->quantity);
        $this->assertSame(1, (int) $stock->fresh()->reserved_quantity);
    }
}
