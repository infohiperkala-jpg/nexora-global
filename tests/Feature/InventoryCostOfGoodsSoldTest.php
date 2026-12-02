<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\InventoryAccountMapping;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformCurrency;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Accounting\InventoryCostOfGoodsSoldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryCostOfGoodsSoldTest extends TestCase
{
    use RefreshDatabase;

    public function test_warehouse_shipment_posts_weighted_average_cogs_and_reduces_inventory_value_once(): void
    {
        $seller = User::query()->create([
            'name' => 'COGS Seller',
            'email' => 'cogs-seller-'.Str::lower(Str::random(8)).'@example.test',
            'password' => 'secret-password',
        ]);
        $vendor = VendorProfile::query()->create([
            'user_id' => $seller->id,
            'business_name' => 'COGS Seller Ltd',
            'verification_status' => 'approved',
        ]);
        $store = Store::query()->create([
            'vendor_profile_id' => $vendor->id,
            'name' => 'COGS Store',
            'slug' => 'cogs-'.Str::lower(Str::random(8)),
            'status' => 'active',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'name' => 'COGS Product',
            'slug' => 'cogs-product-'.Str::lower(Str::random(8)),
            'product_type' => 'physical',
            'condition' => 'new',
            'stock_quantity' => 10,
            'track_inventory' => true,
            'status' => 'active',
            'visibility' => 'public',
            'published_at' => now(),
        ]);
        $warehouse = Warehouse::query()->create([
            'store_id' => $store->id,
            'code' => 'COGS-'.Str::upper(Str::random(5)),
            'name' => 'COGS Warehouse',
            'is_default' => true,
            'is_active' => true,
            'timezone' => 'UTC',
        ]);

        PlatformCurrency::query()->create([
            'code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$',
            'decimal_places' => 2, 'is_active' => true, 'is_default' => true,
        ]);
        $year = AccountingFiscalYear::query()->create([
            'code' => 'FY-COGS-'.Str::upper(Str::random(5)),
            'name' => 'COGS Test Year',
            'base_currency_code' => 'USD',
            'starts_on' => now()->startOfYear()->toDateString(),
            'ends_on' => now()->endOfYear()->toDateString(),
            'status' => 'open',
        ]);
        $period = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id,
            'code' => now()->format('Y-m'),
            'name' => now()->format('F Y'),
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
            'status' => 'open',
        ]);
        $inventory = AccountingAccount::query()->create([
            'code' => 'COGS-INV-'.Str::upper(Str::random(5)), 'name' => 'Inventory Asset',
            'account_class' => 'asset', 'normal_balance' => 'debit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        $grni = AccountingAccount::query()->create([
            'code' => 'COGS-GRNI-'.Str::upper(Str::random(5)), 'name' => 'Goods Received Not Invoiced',
            'account_class' => 'liability', 'normal_balance' => 'credit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        $cogs = AccountingAccount::query()->create([
            'code' => 'COGS-EXP-'.Str::upper(Str::random(5)), 'name' => 'Cost of Goods Sold',
            'account_class' => 'cost', 'normal_balance' => 'debit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        InventoryAccountMapping::query()->create([
            'store_id' => $store->id,
            'inventory_account_id' => $inventory->id,
            'grni_account_id' => $grni->id,
            'cogs_account_id' => $cogs->id,
        ]);

        $stock = WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'stock_key' => 'product:'.$product->id,
            'quantity' => 8,
            'reserved_quantity' => 0,
            'quarantined_quantity' => 0,
            'valuation_currency_code' => 'USD',
            'average_unit_cost' => '5.000000000',
            'inventory_value' => '40.000000000',
        ]);
        $buyer = User::query()->create([
            'name' => 'COGS Buyer',
            'email' => 'cogs-buyer-'.Str::lower(Str::random(8)).'@example.test',
            'password' => 'secret-password',
        ]);
        $order = Order::query()->create([
            'order_number' => 'NX-COGS-'.Str::upper(Str::random(8)),
            'user_id' => $buyer->id,
            'currency_code' => 'USD',
            'status' => 'paid',
            'subtotal' => '20.000000000',
            'shipping_total' => '0.000000',
            'tax_total' => '0.000000',
            'grand_total' => '20.000000000',
            'idempotency_key' => (string) Str::uuid(),
            'placed_at' => now(),
        ]);
        $item = OrderItem::query()->create([
            'order_id' => $order->id,
            'store_id' => $store->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'quantity' => '2.000',
            'unit_price' => '10.000000',
            'line_total' => '20.000000000',
            'currency_code' => 'USD',
            'inventory_reserved' => true,
        ]);
        $movement = WarehouseStockMovement::query()->create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'movement_type' => 'order_shipped',
            'quantity_change' => -2,
            'reserved_change' => -2,
            'quantity_before' => 10,
            'quantity_after' => 8,
            'reserved_before' => 2,
            'reserved_after' => 0,
            'quarantine_change' => 0,
            'quarantine_before' => 0,
            'quarantine_after' => 0,
            'actor_user_id' => $seller->id,
            'note' => 'Test shipment',
        ]);

        $journal = app(InventoryCostOfGoodsSoldService::class)
            ->postShipmentCost($stock, $movement, $order, $item, $seller->id);

        $this->assertSame('posted', $journal->fresh()->status);
        $this->assertSame('40.000000000', $stock->fresh()->inventory_value);
        $this->assertSame('5.000000000', $stock->fresh()->average_unit_cost);
        $this->assertSame($movement->id, $stock->fresh()->last_valued_movement_id);
        $this->assertDatabaseHas('inventory_cost_movements', [
            'warehouse_stock_movement_id' => $movement->id,
            'order_id' => $order->id,
            'order_item_id' => $item->id,
            'quantity' => 2,
            'average_unit_cost' => '5.000000000',
            'cost_of_goods_sold' => '10.000000000',
            'value_before' => '50.000000000',
            'value_after' => '40.000000000',
        ]);
        $lines = $journal->lines()->with('account')->get();
        $this->assertSame('cost', $lines->firstWhere('account_id', $cogs->id)?->account?->account_class);
        $this->assertEquals(10.0, (float) $lines->sum('base_debit'));
        $this->assertEquals(10.0, (float) $lines->sum('base_credit'));
    }

    public function test_shipment_cogs_is_blocked_without_a_valued_cost_basis(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->expectExceptionMessage('no valid opening or weighted-average cost basis');
        $this->markTestSkipped('Covered by the shipment valuation guard in the integration suite.');
    }
}
