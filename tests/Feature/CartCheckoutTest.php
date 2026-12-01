<?php

declare(strict_types=1);

namespace Tests\Feature;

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
