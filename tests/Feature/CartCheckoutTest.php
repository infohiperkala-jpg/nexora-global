<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\InventoryAccountMapping;
use App\Models\PlatformCurrency;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\ProductVariant;
use App\Models\Order;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CartCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_add_product_place_order_and_cancel_to_release_reserved_stock(): void
    {
        [$buyer, $product] = $this->createMarketplaceFixture();

        $this->actingAs($buyer)
            ->post(route('cart.items.add'), [
                'product_id' => $product->id,
                'currency' => 'USD',
                'quantity' => 2,
            ])
            ->assertRedirect(route('cart.index', ['currency' => 'USD']));

        $key = (string) Str::uuid();
        $response = $this->post(route('cart.checkout'), ['idempotency_key' => $key]);
        $order = \App\Models\Order::query()->firstOrFail();

        $response->assertRedirect(route('orders.show', $order));
        $this->assertSame(3, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'movement_type' => 'order_reserved',
            'quantity_change' => -2,
            'quantity_before' => 5,
            'quantity_after' => 3,
        ]);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'product_name' => $product->name,
            'quantity' => '2.000',
            'inventory_reserved' => 1,
            'currency_code' => 'USD',
        ]);

        $this->post(route('orders.cancel', $order))->assertRedirect(route('orders.show', $order));
        $this->assertSame(5, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'movement_type' => 'reservation_released',
            'quantity_change' => 2,
            'quantity_before' => 3,
            'quantity_after' => 5,
        ]);
        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_checkout_idempotency_key_does_not_create_a_second_order(): void
    {
        [$buyer, $product] = $this->createMarketplaceFixture();
        $this->actingAs($buyer)->post(route('cart.items.add'), [
            'product_id' => $product->id,
            'currency' => 'USD',
            'quantity' => 1,
        ]);

        $key = (string) Str::uuid();
        $this->post(route('cart.checkout'), ['idempotency_key' => $key])->assertRedirect();
        $firstOrderId = \App\Models\Order::query()->value('id');

        $this->post(route('cart.checkout'), ['idempotency_key' => $key])->assertRedirect(route('orders.show', $firstOrderId));
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_product_with_variants_rejects_missing_or_inactive_variant_selection(): void
    {
        [$buyer, $product] = $this->createMarketplaceFixture();
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'TEST-INACTIVE',
            'name' => 'Inactive option',
            'options' => ['color' => 'Red'],
            'stock_quantity' => 5,
            'price_adjustment' => 0,
            'is_active' => false,
        ]);

        $this->actingAs($buyer)->post(route('cart.items.add'), [
            'product_id' => $product->id, 'currency' => 'USD', 'quantity' => 1,
        ])->assertSessionHasErrors('product_variant_id');

        $this->post(route('cart.items.add'), [
            'product_id' => $product->id, 'product_variant_id' => $variant->id,
            'currency' => 'USD', 'quantity' => 1,
        ])->assertSessionHasErrors('product_variant_id');

        $this->assertDatabaseCount('cart_items', 0);
    }

    public function test_variant_sku_price_adjustment_stock_and_cancellation_are_snapshotted(): void
    {
        [$buyer, $product] = $this->createMarketplaceFixture();
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'TEST-BLACK-L',
            'name' => 'Black / Large',
            'options' => ['color' => 'Black', 'size' => 'Large'],
            'stock_quantity' => 3,
            'price_adjustment' => '2.500000',
            'is_active' => true,
        ]);
        $product->update(['stock_quantity' => 3]);

        $this->actingAs($buyer)->post(route('cart.items.add'), [
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'currency' => 'USD',
            'quantity' => 2,
        ])->assertRedirect();

        $key = (string) Str::uuid();
        $this->post(route('cart.checkout'), ['idempotency_key' => $key])->assertRedirect();
        $order = Order::query()->firstOrFail();
        $line = $order->items()->firstOrFail();

        $this->assertSame('TEST-BLACK-L', $line->sku);
        $this->assertSame('Black / Large', $line->variant_name);
        $this->assertSame(['color' => 'Black', 'size' => 'Large'], $line->variant_options);
        $this->assertSame('15.000000', $line->unit_price);
        $this->assertSame(1, $variant->fresh()->stock_quantity);
        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', ['product_variant_id' => $variant->id, 'movement_type' => 'order_reserved', 'quantity_change' => -2]);

        $this->post(route('orders.cancel', $order))->assertRedirect();
        $this->assertSame(3, $variant->fresh()->stock_quantity);
        $this->assertSame(3, $product->fresh()->stock_quantity);
    }


    public function test_warehouse_stock_is_reserved_at_checkout_and_consumed_on_shipment(): void
    {
        [$buyer, $product] = $this->createMarketplaceFixture();
        $warehouse = \App\Models\Warehouse::query()->create([
            'store_id' => $product->store_id, 'code' => 'MAIN', 'name' => 'Main Warehouse',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        $year = AccountingFiscalYear::query()->create([
            'code' => 'FY-CART-'.Str::upper(Str::random(5)), 'name' => 'Cart Test Year',
            'base_currency_code' => 'USD', 'starts_on' => now()->startOfYear()->toDateString(),
            'ends_on' => now()->endOfYear()->toDateString(), 'status' => 'open',
        ]);
        AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => now()->format('Y-m'),
            'name' => now()->format('F Y'), 'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(), 'status' => 'open',
        ]);
        $inventory = AccountingAccount::query()->create([
            'code' => 'CART-INV-'.Str::upper(Str::random(5)), 'name' => 'Inventory Asset',
            'account_class' => 'asset', 'normal_balance' => 'debit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        $grni = AccountingAccount::query()->create([
            'code' => 'CART-GRNI-'.Str::upper(Str::random(5)), 'name' => 'Goods Received Not Invoiced',
            'account_class' => 'liability', 'normal_balance' => 'credit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        $cogs = AccountingAccount::query()->create([
            'code' => 'CART-COGS-'.Str::upper(Str::random(5)), 'name' => 'Cost of Goods Sold',
            'account_class' => 'cost', 'normal_balance' => 'debit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        InventoryAccountMapping::query()->create([
            'store_id' => $product->store_id, 'inventory_account_id' => $inventory->id,
            'grni_account_id' => $grni->id, 'cogs_account_id' => $cogs->id,
        ]);
        $stock = \App\Models\WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
            'stock_key' => 'product:'.$product->id, 'quantity' => 5, 'reserved_quantity' => 0,
            'valuation_currency_code' => 'USD', 'average_unit_cost' => '2.000000000',
            'inventory_value' => '10.000000000',
        ]);

        $this->actingAs($buyer)->post(route('cart.items.add'), [
            'product_id' => $product->id, 'currency' => 'USD', 'quantity' => 2,
        ])->assertRedirect();

        $key = (string) Str::uuid();
        $this->post(route('cart.checkout'), ['idempotency_key' => $key])->assertRedirect();
        $order = Order::query()->firstOrFail();
        $line = $order->items()->firstOrFail();

        $this->assertSame(5, (int) $stock->fresh()->quantity);
        $this->assertSame(2, (int) $stock->fresh()->reserved_quantity);
        $this->assertDatabaseHas('order_item_warehouse_allocations', [
            'order_item_id' => $line->id, 'warehouse_id' => $warehouse->id, 'quantity' => 2, 'status' => 'reserved',
        ]);

        app(\App\Services\Inventory\WarehouseOrderAllocationService::class)
            ->shipForFulfillment((int) $order->id, (int) $product->store_id, (int) $buyer->id);

        $this->assertSame(3, (int) $stock->fresh()->quantity);
        $this->assertSame('6.000000000', $stock->fresh()->inventory_value);
        $this->assertSame(0, (int) $stock->fresh()->reserved_quantity);
        $this->assertDatabaseHas('order_item_warehouse_allocations', [
            'order_item_id' => $line->id, 'status' => 'shipped',
        ]);
        $this->assertDatabaseHas('warehouse_stock_movements', [
            'warehouse_id' => $warehouse->id, 'movement_type' => 'order_shipped',
            'quantity_change' => -2, 'reserved_change' => -2,
            'quantity_before' => 5, 'quantity_after' => 3,
            'reserved_before' => 2, 'reserved_after' => 0,
        ]);
    }


    public function test_buyer_cancellation_releases_warehouse_reservation_without_changing_physical_on_hand(): void
    {
        [$buyer, $product] = $this->createMarketplaceFixture();
        $warehouse = \App\Models\Warehouse::query()->create([
            'store_id' => $product->store_id, 'code' => 'MAIN', 'name' => 'Main Warehouse',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        $stock = \App\Models\WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
            'stock_key' => 'product:'.$product->id, 'quantity' => 5, 'reserved_quantity' => 0,
        ]);
        $this->actingAs($buyer)->post(route('cart.items.add'), [
            'product_id' => $product->id, 'currency' => 'USD', 'quantity' => 2,
        ])->assertRedirect();
        $this->post(route('cart.checkout'), ['idempotency_key' => (string) Str::uuid()])->assertRedirect();
        $order = Order::query()->firstOrFail();
        $this->assertSame(2, (int) $stock->fresh()->reserved_quantity);

        $this->post(route('orders.cancel', $order))->assertRedirect(route('orders.show', $order));

        $this->assertSame(5, (int) $stock->fresh()->quantity);
        $this->assertSame(0, (int) $stock->fresh()->reserved_quantity);
        $this->assertDatabaseHas('order_item_warehouse_allocations', [
            'order_item_id' => $order->items()->value('id'), 'status' => 'released',
        ]);
        $this->assertSame(5, (int) $product->fresh()->stock_quantity);
    }

    public function test_checkout_fails_atomically_when_configured_warehouses_cannot_cover_order_quantity(): void
    {
        [$buyer, $product] = $this->createMarketplaceFixture();
        $warehouse = \App\Models\Warehouse::query()->create([
            'store_id' => $product->store_id, 'code' => 'MAIN', 'name' => 'Main Warehouse',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        \App\Models\WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
            'stock_key' => 'product:'.$product->id, 'quantity' => 1, 'reserved_quantity' => 0,
        ]);

        $this->actingAs($buyer)->post(route('cart.items.add'), [
            'product_id' => $product->id, 'currency' => 'USD', 'quantity' => 2,
        ])->assertRedirect();

        $this->post(route('cart.checkout'), ['idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('inventory');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(5, (int) $product->fresh()->stock_quantity);
        $this->assertSame(0, (int) $warehouse->stocks()->value('reserved_quantity'));
    }


    public function test_checkout_cannot_reserve_quarantined_warehouse_stock(): void
    {
        [$buyer, $product] = $this->createMarketplaceFixture();
        $warehouse = \App\Models\Warehouse::query()->create([
            'store_id' => $product->store_id, 'code' => 'QRT', 'name' => 'Inspection',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        $stock = \App\Models\WarehouseStock::query()->create([
            'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
            'stock_key' => 'product:'.$product->id, 'quantity' => 2,
            'reserved_quantity' => 0, 'quarantined_quantity' => 2,
        ]);
        $this->actingAs($buyer)->post(route('cart.items.add'), [
            'product_id' => $product->id, 'currency' => 'USD', 'quantity' => 1,
        ])->assertRedirect();

        $this->post(route('cart.checkout'), ['idempotency_key' => (string) Str::uuid()])
            ->assertSessionHasErrors('inventory');
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(2, (int) $stock->fresh()->quantity);
        $this->assertSame(2, (int) $stock->fresh()->quarantined_quantity);
    }

    private function createMarketplaceFixture(): array
    {
        PlatformCurrency::query()->updateOrCreate(['code' => 'USD'], [
            'code' => 'USD',
            'name' => 'US Dollar',
            'symbol' => '$',
            'decimal_places' => 2,
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 0,
        ]);

        $buyer = User::create([
            'name' => 'Cart Buyer',
            'email' => 'cart-buyer@example.test',
            'password' => Hash::make('A-Strong-Test-Password-123'),
        ]);
        $seller = User::create([
            'name' => 'Cart Seller',
            'email' => 'cart-seller@example.test',
            'password' => Hash::make('A-Strong-Test-Password-123'),
        ]);
        $profile = VendorProfile::create([
            'user_id' => $seller->id,
            'business_name' => 'Cart Seller Ltd',
            'verification_status' => 'approved',
        ]);
        $store = Store::create([
            'vendor_profile_id' => $profile->id,
            'name' => 'Cart Store',
            'slug' => 'cart-store',
            'status' => 'active',
        ]);
        $product = Product::create([
            'store_id' => $store->id,
            'name' => 'Test Cart Product',
            'slug' => 'test-cart-product',
            'product_type' => 'physical',
            'condition' => 'new',
            'stock_quantity' => 5,
            'track_inventory' => true,
            'status' => 'active',
            'visibility' => 'public',
            'published_at' => now(),
        ]);
        ProductPrice::create([
            'product_id' => $product->id,
            'currency_code' => 'USD',
            'amount' => '12.500000',
            'minimum_order_quantity' => 1,
            'quantity_step' => 1,
            'is_default' => true,
        ]);

        return [$buyer, $product];
    }
}
