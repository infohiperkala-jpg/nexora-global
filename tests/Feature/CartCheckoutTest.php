<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PlatformCurrency;
use App\Models\Product;
use App\Models\ProductPrice;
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
