<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LedgerTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorCommissionRule;
use App\Models\VendorFulfillment;
use App\Models\VendorProfile;
use App\Services\VendorFinanceService;
use App\Services\VendorFulfillmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VendorFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_delivery_posts_vendor_net_and_platform_commission_once(): void
    {
        [$order, $vendor, $store, $admin] = $this->createPaidOrder();
        $fulfillments = app(VendorFulfillmentService::class);
        $fulfillments->createForPaidOrder($order);
        $fulfillment = VendorFulfillment::query()->where('order_id', $order->id)->where('store_id', $store->id)->firstOrFail();

        $fulfillments->markShipped($fulfillment, $vendor, $admin->id, 'Parcel carrier', 'TRACK-123456', 'Package handed to carrier');
        $this->assertSame('shipped', $fulfillment->fresh()->status);

        $fulfillments->confirmDelivered($fulfillment, $admin->id, 'Carrier proof checked', app(VendorFinanceService::class));

        $this->assertSame('delivered', $fulfillment->fresh()->status);\n        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame('112.500000000', app(VendorFinanceService::class)->balance($vendor, 'USD'));
        $this->assertDatabaseCount('ledger_transactions', 1);
        $entries = LedgerTransaction::query()->firstOrFail()->entries()->with('account')->get();
        $this->assertSame('125.000000000', $entries->firstWhere('account.code', 'CUSTOMER_ORDER_LIABILITY')?->debit);
        $this->assertSame('112.500000000', $entries->firstWhere('account.code', 'VENDOR_PAYABLE')?->credit);
        $this->assertSame('12.500000000', $entries->firstWhere('account.code', 'PLATFORM_COMMISSION_REVENUE')?->credit);
    }

    public function test_fulfillment_cannot_open_for_unpaid_order(): void
    {
        [$order] = $this->createPaidOrder();
        $order->update(['status' => 'pending_payment']);
        try {
            app(VendorFulfillmentService::class)->createForPaidOrder($order);
            $this->fail('Unpaid orders must not open seller fulfillment.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('vendor_fulfillments', 0);
        }
    }

    public function test_fulfillment_settlement_is_blocked_if_shipping_or_tax_is_not_allocated(): void
    {
        [$order, $vendor, $store, $admin] = $this->createPaidOrder();
        $order->update(['grand_total' => '130.000000000']);\n        PaymentAttempt::query()->where('order_id', $order->id)->update(['amount' => '130.000000000']);
        $service = app(VendorFulfillmentService::class);
        $service->createForPaidOrder($order);
        $fulfillment = VendorFulfillment::query()->firstOrFail();
        $service->markShipped($fulfillment, $vendor, $admin->id, 'Parcel carrier', 'TRACK-ABC123', null);

        try {
            $service->confirmDelivered($fulfillment, $admin->id, 'Delivery evidence checked', app(VendorFinanceService::class));
            $this->fail('Unallocated order amounts must block settlement.');
        } catch (\RuntimeException) {
            $this->assertSame('shipped', $fulfillment->fresh()->status);
            $this->assertDatabaseCount('ledger_transactions', 0);
        }
    }

    public function test_multi_store_order_is_completed_only_after_each_store_is_delivered(): void
    {
        [$order, $firstVendor, $firstStore, $admin] = $this->createPaidOrder();
        $secondSeller = User::create(['name' => 'Second Seller', 'email' => 'fulfillment-second-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $secondVendor = VendorProfile::create(['user_id' => $secondSeller->id, 'business_name' => 'Second Fulfillment Vendor', 'verification_status' => 'approved']);
        $secondStore = Store::create(['vendor_profile_id' => $secondVendor->id, 'name' => 'Second Fulfillment Store', 'slug' => 'fulfillment-second-'.Str::lower(Str::random(8)), 'status' => 'active']);
        OrderItem::create([
            'order_id' => $order->id,
            'store_id' => $secondStore->id,
            'product_name' => 'Second seller item',
            'quantity' => '1.000',
            'unit_price' => '75.000000',
            'line_total' => '75.000000000',
            'currency_code' => 'USD',
            'inventory_reserved' => false,
        ]);
        $order->update(['subtotal' => '200.000000000', 'grand_total' => '200.000000000']);
        PaymentAttempt::query()->where('order_id', $order->id)->update(['amount' => '200.000000000']);

        $service = app(VendorFulfillmentService::class);
        $service->createForPaidOrder($order);
        $records = VendorFulfillment::query()->where('order_id', $order->id)->orderBy('store_id')->get();
        $this->assertCount(2, $records);
        $service->markShipped($records[0], $firstVendor, $admin->id, 'Carrier A', 'TRACK-AAAAAA', null);
        $service->markShipped($records[1], $secondVendor, $admin->id, 'Carrier B', 'TRACK-BBBBBB', null);

        $service->confirmDelivered($records[0], $admin->id, 'First delivery verified', app(VendorFinanceService::class));
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertSame('112.500000000', app(VendorFinanceService::class)->balance($firstVendor, 'USD'));
        $this->assertSame('0.000000000', app(VendorFinanceService::class)->balance($secondVendor, 'USD'));

        $service->confirmDelivered($records[1], $admin->id, 'Second delivery verified', app(VendorFinanceService::class));
        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame('67.500000000', app(VendorFinanceService::class)->balance($secondVendor, 'USD'));
        $this->assertDatabaseCount('ledger_transactions', 2);
    }

    private function createPaidOrder(): array
    {
        $buyer = User::create(['name' => 'Buyer', 'email' => 'fulfillment-buyer-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $seller = User::create(['name' => 'Seller', 'email' => 'fulfillment-seller-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $admin = User::create(['name' => 'Admin', 'email' => 'fulfillment-admin-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $vendor = VendorProfile::create(['user_id' => $seller->id, 'business_name' => 'Fulfillment Vendor', 'verification_status' => 'approved']);
        $store = Store::create(['vendor_profile_id' => $vendor->id, 'name' => 'Fulfillment Store', 'slug' => 'fulfillment-'.Str::lower(Str::random(8)), 'status' => 'active']);

        $order = Order::create([
            'order_number' => 'NX-'.Str::upper(Str::random(12)),
            'user_id' => $buyer->id,
            'currency_code' => 'USD',
            'status' => 'paid',
            'subtotal' => '125.000000000',
            'shipping_total' => '0.000000',
            'tax_total' => '0.000000',
            'grand_total' => '125.000000000',
            'idempotency_key' => (string) Str::uuid(),
            'placed_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'store_id' => $store->id,
            'product_name' => 'Delivered item',
            'quantity' => '1.000',
            'unit_price' => '125.000000',
            'line_total' => '125.000000000',
            'currency_code' => 'USD',
            'inventory_reserved' => false,
        ]);

        $method = PaymentMethod::create(['code' => 'test-fulfillment', 'name' => 'Test payment', 'driver' => 'test', 'connection_status' => 'connected', 'is_active' => true]);
        PaymentAttempt::create([
            'order_id' => $order->id,
            'payment_method_id' => $method->id,
            'attempt_number' => 'PAY-'.Str::upper(Str::random(12)),
            'status' => 'succeeded',
            'amount' => '125.000000000',
            'currency_code' => 'USD',
            'idempotency_key' => (string) Str::uuid(),
            'confirmed_at' => now(),
        ]);

        VendorCommissionRule::query()->where('scope_key', 'platform')->update([
            'commission_bps' => 1000,
            'effective_from' => now()->subDay(),
            'is_active' => true,
        ]);

        return [$order, $vendor, $store, $admin];
    }
}
