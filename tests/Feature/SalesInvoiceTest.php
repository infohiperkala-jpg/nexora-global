<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\InvoiceProfile;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Role;
use App\Models\SalesInvoice;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use App\Services\Invoices\SalesInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class SalesInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $buyer = User::query()->create(['name' => 'Invoice Buyer', 'email' => 'invoice-buyer@example.test', 'password' => 'secret-password']);
        $vendor = User::query()->create(['name' => 'Invoice Vendor', 'email' => 'invoice-vendor@example.test', 'password' => 'secret-password']);
        $profile = VendorProfile::query()->create(['user_id' => $vendor->id, 'business_name' => 'Invoice Vendor Ltd', 'verification_status' => 'approved']);
        $store = Store::query()->create(['vendor_profile_id' => $profile->id, 'name' => 'Invoice Store', 'slug' => 'invoice-store', 'status' => 'active']);
        $order = Order::query()->create([
            'order_number' => 'INV-ORDER-1', 'user_id' => $buyer->id, 'currency_code' => 'EUR',
            'status' => 'paid', 'subtotal' => '25.000000000', 'shipping_total' => '0.000000',
            'tax_total' => '0.000000', 'grand_total' => '25.000000000',
            'idempotency_key' => 'invoice-order-key-1', 'placed_at' => now(),
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id, 'store_id' => $store->id, 'product_name' => 'Sample Product',
            'sku' => 'SAMPLE-1', 'quantity' => '2.000', 'unit_price' => '12.500000',
            'line_total' => '25.000000000', 'currency_code' => 'EUR', 'inventory_reserved' => false,
        ]);

        return [$buyer, $store, $order];
    }

    public function test_proforma_is_issued_without_posting_an_accounting_journal(): void
    {
        [$buyer, $store, $order] = $this->fixture();
        InvoiceProfile::query()->create(['store_id' => $store->id, 'invoice_prefix' => 'NX']);
        $service = app(SalesInvoiceService::class);
        $draft = $service->createFromOrder($order, $store->id, 'proforma', $buyer->id, '2026-12-31');
        $issued = $service->issue($draft, $buyer->id);

        $this->assertSame('issued', $issued->status);
        $this->assertStringContainsString('-PI-', $issued->invoice_number);
        $this->assertSame('25.000000000', $issued->grand_total);
        $this->assertSame('tax_not_assessed', $issued->tax_status);
        $this->assertSame('2026-12-31', $issued->valid_until->toDateString());
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_official_invoice_requires_a_verified_country_profile_and_snapshots_seller_identity(): void
    {
        [$buyer, $store, $order] = $this->fixture();
        $profile = InvoiceProfile::query()->create(['store_id' => $store->id, 'invoice_prefix' => 'NX']);
        $service = app(SalesInvoiceService::class);
        $draft = $service->createFromOrder($order, $store->id, 'official', $buyer->id);

        try {
            $service->issue($draft, $buyer->id);
            $this->fail('Official invoice should be blocked until legal profile is configured.');
        } catch (ValidationException) {
            $this->assertSame('draft', $draft->fresh()->status);
        }

        $profile->update([
            'country_code' => 'DE', 'legal_name' => 'Invoice Vendor GmbH',
            'tax_number' => 'DE-TEST-123', 'registered_address' => 'Registered business address',
            'tax_regime_reference' => 'Admin-reviewed German tax profile', 'official_enabled' => true,
        ]);
        $issued = $service->issue($draft, $buyer->id);

        $this->assertSame('issued', $issued->status);
        $this->assertSame('Invoice Vendor GmbH', $issued->seller_legal_name);
        $this->assertSame('DE-TEST-123', $issued->seller_tax_number);
        $this->assertSame('DE', $issued->seller_country_code);
        $this->assertSame('tax_not_assessed', $issued->tax_status);
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_issued_invoice_and_lines_are_immutable_and_can_only_be_voided_with_reason(): void
    {
        [$buyer, $store, $order] = $this->fixture();
        InvoiceProfile::query()->create(['store_id' => $store->id, 'invoice_prefix' => 'NX']);
        $service = app(SalesInvoiceService::class);
        $invoice = $service->issue($service->createFromOrder($order, $store->id, 'informal', $buyer->id), $buyer->id);

        try {
            $invoice->update(['buyer_name' => 'Tampered']);
            $this->fail('Issued invoice header should be immutable.');
        } catch (LogicException) {
            $this->assertSame('issued', $invoice->fresh()->status);
        }

        $line = $invoice->lines()->firstOrFail();
        $this->expectException(LogicException::class);
        $line->update(['description' => 'Tampered line']);
    }

    public function test_void_keeps_the_issued_invoice_record_and_reason(): void
    {
        [$buyer, $store, $order] = $this->fixture();
        InvoiceProfile::query()->create(['store_id' => $store->id, 'invoice_prefix' => 'NX']);
        $service = app(SalesInvoiceService::class);
        $invoice = $service->issue($service->createFromOrder($order, $store->id, 'informal', $buyer->id), $buyer->id);
        $voided = $service->void($invoice, $buyer->id, 'Duplicate document created in error');

        $this->assertSame('void', $voided->status);
        $this->assertSame('Duplicate document created in error', $voided->void_reason);
        $this->assertSame($buyer->id, $voided->voided_by);
        $this->assertNotNull($voided->voided_at);
        $this->assertDatabaseHas('sales_invoices', ['id' => $invoice->id, 'status' => 'void']);
    }
}
