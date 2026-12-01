<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturnRequest;
use App\Models\PaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\RefundAttempt;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorFulfillment;
use App\Models\VendorProfile;
use App\Services\OrderReturnService;
use App\Services\Payments\RefundAccountingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class RefundAccountingTest extends TestCase
{
    use RefreshDatabase;

    public function test_partial_refunds_reverse_vendor_payable_and_commission_exactly_once(): void
    {
        [$return, $vendor, $fulfillment, $payment] = $this->createRefundFixture();
        $this->createOriginalSettlement($fulfillment, $vendor, '100.000000000', '90.000000000', '10.000000000');

        $first = $this->createVerifiedRefund($return, $payment, '40.000000000', 'refund-one');
        $ledgerOne = app(RefundAccountingService::class)->account($first);
        $this->assertSame('partially_refunded', $return->fresh()->status);
        $this->assertSame('36.000000000', $ledgerOne->entries()->where('ledger_account_id', LedgerAccount::where('code', 'VENDOR_PAYABLE')->value('id'))->value('debit'));
        $this->assertSame('4.000000000', $ledgerOne->entries()->where('ledger_account_id', LedgerAccount::where('code', 'PLATFORM_COMMISSION_REVENUE')->value('id'))->value('debit'));

        $second = $this->createVerifiedRefund($return, $payment, '60.000000000', 'refund-two');
        $ledgerTwo = app(RefundAccountingService::class)->account($second);
        $this->assertSame('refunded', $return->fresh()->status);
        $this->assertSame('54.000000000', $ledgerTwo->entries()->where('ledger_account_id', LedgerAccount::where('code', 'VENDOR_PAYABLE')->value('id'))->value('debit'));
        $this->assertSame('0.000000000', app(\App\Services\VendorFinanceService::class)->balance($vendor, 'USD'));
        $this->assertDatabaseCount('ledger_transactions', 3);

        $again = app(RefundAccountingService::class)->account($first);
        $this->assertSame($ledgerOne->id, $again->id);
        $this->assertDatabaseCount('ledger_transactions', 3);
    }

    public function test_refund_after_vendor_payout_creates_vendor_recovery_receivable(): void
    {
        [$return, $vendor, $fulfillment, $payment] = $this->createRefundFixture();
        $this->createOriginalSettlement($fulfillment, $vendor, '100.000000000', '90.000000000', '10.000000000');

        $payable = LedgerAccount::where('code', 'VENDOR_PAYABLE')->firstOrFail();
        $withdrawal = LedgerAccount::where('code', 'VENDOR_WITHDRAWAL_PAYABLE')->firstOrFail();
        $clearing = LedgerAccount::where('code', 'PAYMENT_CLEARING')->firstOrFail();
        $payout = LedgerTransaction::create(['transaction_number' => 'LGR-'.Str::upper(Str::random(14)), 'source_type' => 'test_vendor_payout', 'source_id' => 1, 'description' => 'Test vendor payout', 'posted_at' => now()]);
        $payout->entries()->createMany([
            ['ledger_account_id' => $payable->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => '90.000000000', 'credit' => '0.000000000'],
            ['ledger_account_id' => $withdrawal->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => '0.000000000', 'credit' => '90.000000000'],
        ]);
        $paid = LedgerTransaction::create(['transaction_number' => 'LGR-'.Str::upper(Str::random(14)), 'source_type' => 'test_vendor_payout_paid', 'source_id' => 1, 'description' => 'Test payout paid', 'posted_at' => now()]);
        $paid->entries()->createMany([
            ['ledger_account_id' => $withdrawal->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => '90.000000000', 'credit' => '0.000000000'],
            ['ledger_account_id' => $clearing->id, 'vendor_profile_id' => null, 'currency_code' => 'USD', 'debit' => '0.000000000', 'credit' => '90.000000000'],
        ]);

        $refund = $this->createVerifiedRefund($return, $payment, '40.000000000', 'refund-paid-vendor');
        $ledger = app(RefundAccountingService::class)->account($refund);
        $receivableId = LedgerAccount::where('code', 'VENDOR_RECOVERY_RECEIVABLE')->value('id');
        $this->assertSame('36.000000000', $ledger->entries()->where('ledger_account_id', $receivableId)->value('debit'));
        $this->assertSame('4.000000000', $ledger->entries()->where('ledger_account_id', LedgerAccount::where('code', 'PLATFORM_COMMISSION_REVENUE')->value('id'))->value('debit'));
        $this->assertSame('partially_refunded', $return->fresh()->status);
    }

    private function createRefundFixture(): array
    {
        $buyer = User::create(['name' => 'Refund Buyer', 'email' => 'refund-buyer-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $seller = User::create(['name' => 'Refund Seller', 'email' => 'refund-seller-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $admin = User::create(['name' => 'Refund Admin', 'email' => 'refund-admin-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $vendor = VendorProfile::create(['user_id' => $seller->id, 'business_name' => 'Refund Vendor', 'verification_status' => 'approved']);
        $store = Store::create(['vendor_profile_id' => $vendor->id, 'name' => 'Refund Store', 'slug' => 'refund-'.Str::lower(Str::random(8)), 'status' => 'active']);
        $order = Order::create([
            'order_number' => 'NX-'.Str::upper(Str::random(12)), 'user_id' => $buyer->id,
            'currency_code' => 'USD', 'status' => 'delivered', 'subtotal' => '100.000000000',
            'shipping_total' => '0.000000000', 'tax_total' => '0.000000000', 'grand_total' => '100.000000000',
            'idempotency_key' => (string) Str::uuid(), 'placed_at' => now()->subDay(),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id, 'store_id' => $store->id, 'product_name' => 'Refund item',
            'quantity' => '1.000', 'unit_price' => '100.000000', 'line_total' => '100.000000000',
            'currency_code' => 'USD', 'inventory_reserved' => false,
        ]);
        $fulfillment = VendorFulfillment::create(['order_id' => $order->id, 'store_id' => $store->id, 'status' => 'delivered', 'delivered_at' => now()]);
        $method = PaymentMethod::create(['code' => 'refund-test-'.Str::lower(Str::random(6)), 'name' => 'Refund test payment', 'driver' => 'test', 'connection_status' => 'connected', 'is_active' => true]);
        $payment = PaymentAttempt::create([
            'order_id' => $order->id, 'payment_method_id' => $method->id,
            'attempt_number' => 'PAY-'.Str::upper(Str::random(12)), 'provider_reference' => 'PAYREF-'.Str::upper(Str::random(8)),
            'status' => 'succeeded', 'amount' => '100.000000000', 'currency_code' => 'USD',
            'idempotency_key' => (string) Str::uuid(), 'confirmed_at' => now(),
        ]);
        $return = app(OrderReturnService::class)->create($order, $item, $buyer, '1.000', 'damaged', 'Refund accounting test');
        app(OrderReturnService::class)->review($return, $admin->id, 'approve', 'Approved');
        app(OrderReturnService::class)->confirmItemReceived($return->fresh(), $admin->id, 'Received and inspected');
        app(OrderReturnService::class)->queueRefund($return->fresh(), $admin->id, 'Ready for verified refund');
        return [$return->fresh(), $vendor, $fulfillment, $payment];
    }

    private function createOriginalSettlement(VendorFulfillment $fulfillment, VendorProfile $vendor, string $gross, string $net, string $commission): void
    {
        $accounts = LedgerAccount::query()->get()->keyBy('code');
        $ledger = LedgerTransaction::create([
            'transaction_number' => 'LGR-'.Str::upper(Str::random(14)),
            'source_type' => VendorFulfillment::class,
            'source_id' => $fulfillment->id,
            'description' => 'Original delivered fulfillment settlement',
            'posted_at' => now(),
        ]);
        $ledger->entries()->createMany([
            ['ledger_account_id' => $accounts['CUSTOMER_ORDER_LIABILITY']->id, 'vendor_profile_id' => null, 'currency_code' => 'USD', 'debit' => $gross, 'credit' => '0.000000000', 'memo' => 'Release customer order liability'],
            ['ledger_account_id' => $accounts['VENDOR_PAYABLE']->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => '0.000000000', 'credit' => $net, 'memo' => 'Vendor net proceeds'],
            ['ledger_account_id' => $accounts['PLATFORM_COMMISSION_REVENUE']->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => '0.000000000', 'credit' => $commission, 'memo' => 'Platform commission at 1000 basis points'],
        ]);
    }

    private function createVerifiedRefund(OrderReturnRequest $return, PaymentAttempt $payment, string $amount, string $key): RefundAttempt
    {
        return RefundAttempt::create([
            'order_return_request_id' => $return->id,
            'payment_attempt_id' => $payment->id,
            'payment_method_id' => $payment->payment_method_id,
            'attempt_number' => 'RFD-'.Str::upper(Str::random(14)),
            'provider_reference' => 'REF-'.Str::upper(Str::random(8)),
            'status' => 'verified_pending_accounting',
            'amount' => $amount,
            'currency_code' => 'USD',
            'idempotency_key' => $key,
            'verified_at' => now(),
        ]);
    }
}
