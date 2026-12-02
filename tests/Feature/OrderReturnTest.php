<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Document;
use App\Models\OrderItem;
use App\Models\OrderReturnRequest;
use App\Models\PaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorFulfillment;
use App\Models\VendorProfile;
use App\Services\OrderReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_can_request_return_only_after_verified_delivery(): void
    {
        [$order, $item, $buyer] = $this->createDeliveredOrder();
        $request = app(OrderReturnService::class)->create($order, $item, $buyer, '1.000', 'damaged', 'Box arrived damaged');
        $this->assertSame('requested', $request->status);
        $this->assertSame('1.000', $request->quantity);
        $this->assertDatabaseCount('order_return_requests', 1);
    }


    public function test_buyer_can_attach_evidence_to_return_request_and_admin_can_find_it(): void
    {
        Storage::fake('local');
        [$order, $item, $buyer] = $this->createDeliveredOrder();

        $response = $this->actingAs($buyer)->post(route('orders.returns.store', $order), [
            'order_item_id' => $item->id,
            'quantity' => '1.000',
            'reason_code' => 'damaged',
            'buyer_note' => 'Product arrived damaged',
            'file' => UploadedFile::fake()->create('damage-photo.pdf', 100, 'application/pdf'),
        ]);

        $response->assertRedirect();
        $return = OrderReturnRequest::query()->where('order_id', $order->id)->firstOrFail();
        $document = Document::query()->where('documentable_type', 'return_request')->where('documentable_id', $return->id)->firstOrFail();
        $this->assertSame('return_evidence', $document->category);
        $this->assertSame('customer_shared', $document->visibility);
        Storage::disk('local')->assertExists($document->storage_path);
    }

    public function test_return_quantity_cannot_exceed_purchased_quantity_across_requests(): void
    {
        [$order, $item, $buyer] = $this->createDeliveredOrder();
        $service = app(OrderReturnService::class);
        $service->create($order, $item, $buyer, '0.750', 'damaged', null);
        try {
            $service->create($order, $item, $buyer, '0.500', 'other', null);
            $this->fail('Cumulative return quantity must not exceed the purchased quantity.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('order_return_requests', 1);
        }
    }

    public function test_approval_and_receipt_do_not_post_refund_ledger_entries(): void
    {
        [$order, $item, $buyer, $admin] = $this->createDeliveredOrder();
        $service = app(OrderReturnService::class);
        $request = $service->create($order, $item, $buyer, '1.000', 'not_as_described', null);
        $service->review($request, $admin->id, 'approve', 'Approved after review');
        $service->confirmItemReceived($request->fresh(), $admin->id, 'Returned package inspected');
        $service->queueRefund($request->fresh(), $admin->id, 'Ready for external refund review');
        $this->assertSame('refund_pending', $request->fresh()->status);
        $this->assertDatabaseCount('ledger_transactions', 0);
    }


    public function test_saleable_return_restock_updates_warehouse_and_global_inventory_once(): void
    {
        [$order, $item, $buyer, $admin] = $this->createDeliveredOrder();
        $product = \App\Models\Product::create([
            'store_id' => $item->store_id, 'name' => 'Returned stock', 'slug' => 'returned-stock-'.Str::lower(Str::random(8)),
            'product_type' => 'physical', 'condition' => 'new', 'stock_quantity' => 0, 'track_inventory' => true,
            'status' => 'active', 'visibility' => 'public', 'published_at' => now(),
        ]);
        $item->update(['product_id' => $product->id]);
        $warehouse = \App\Models\Warehouse::create([
            'store_id' => $item->store_id, 'code' => 'RET-'.Str::upper(Str::random(5)), 'name' => 'Returns',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        $return = app(OrderReturnService::class)->create($order, $item, $buyer, '1.000', 'not_as_described', null);
        $service = app(OrderReturnService::class);
        $service->review($return, $admin->id, 'approve', 'Approved');
        $service->confirmItemReceived($return->fresh(), $admin->id, 'Inspected and saleable', 'restock', $warehouse->id);

        $this->assertSame(1, $product->fresh()->stock_quantity);
        $stock = $warehouse->stocks()->firstOrFail();
        $this->assertSame(1, (int) $stock->quantity);
        $this->assertSame(0, (int) $stock->quarantined_quantity);
        $this->assertSame('restock', $return->fresh()->inventory_disposition);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id, 'movement_type' => 'return_restock',
            'reference_type' => OrderReturnRequest::class, 'reference_id' => $return->id, 'quantity_change' => 1,
        ]);
    }

    public function test_direct_scrap_return_records_inventory_audit_without_creating_saleable_stock(): void
    {
        [$order, $item, $buyer, $admin] = $this->createDeliveredOrder();
        $product = \\App\\Models\\Product::create([
            'store_id' => $item->store_id, 'name' => 'Scrapped return', 'slug' => 'scrapped-'.Str::lower(Str::random(8)),
            'product_type' => 'physical', 'condition' => 'new', 'stock_quantity' => 0, 'track_inventory' => true,
            'status' => 'active', 'visibility' => 'public', 'published_at' => now(),
        ]);
        $item->update(['product_id' => $product->id]);

        $service = app(OrderReturnService::class);
        $return = $service->create($order, $item, $buyer, '1.000', 'damaged', null);
        $service->review($return, $admin->id, 'approve', 'Approved');
        $service->confirmItemReceived($return->fresh(), $admin->id, 'Item is unsalvageable', 'scrap');

        $this->assertSame('scrap', $return->fresh()->inventory_disposition);
        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id, 'movement_type' => 'return_scrapped',
            'reference_type' => OrderReturnRequest::class, 'reference_id' => $return->id, 'quantity_change' => 0,
        ]);
        $this->assertDatabaseCount('warehouse_stocks', 0);
    }

    public function test_quarantined_return_is_recorded_physically_but_not_added_to_saleable_stock(): void
    {
        [$order, $item, $buyer, $admin] = $this->createDeliveredOrder();
        $product = \App\Models\Product::create([
            'store_id' => $item->store_id, 'name' => 'Quarantined stock', 'slug' => 'quarantine-'.Str::lower(Str::random(8)),
            'product_type' => 'physical', 'condition' => 'new', 'stock_quantity' => 0, 'track_inventory' => true,
            'status' => 'active', 'visibility' => 'public', 'published_at' => now(),
        ]);
        $item->update(['product_id' => $product->id]);
        $warehouse = \App\Models\Warehouse::create([
            'store_id' => $item->store_id, 'code' => 'QRT-'.Str::upper(Str::random(5)), 'name' => 'Inspection',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        $return = app(OrderReturnService::class)->create($order, $item, $buyer, '1.000', 'damaged', null);
        $service = app(OrderReturnService::class);
        $service->review($return, $admin->id, 'approve', 'Approved for inspection');
        $service->confirmItemReceived($return->fresh(), $admin->id, 'Damage confirmed', 'quarantine', $warehouse->id);

        $stock = $warehouse->stocks()->firstOrFail();
        $this->assertSame(0, $product->fresh()->stock_quantity);
        $this->assertSame(1, (int) $stock->quantity);
        $this->assertSame(1, (int) $stock->quarantined_quantity);
        $this->assertSame('quarantine', $return->fresh()->inventory_disposition);
        $this->assertDatabaseMissing('inventory_movements', [
            'product_id' => $product->id, 'movement_type' => 'return_restock', 'reference_id' => $return->id,
        ]);
    }


    public function test_quarantine_can_be_released_to_saleable_stock_only_after_a_second_inspection(): void
    {
        [$order, $item, $buyer, $admin] = $this->createDeliveredOrder();
        $product = \App\Models\Product::create([
            'store_id' => $item->store_id, 'name' => 'Inspection stock', 'slug' => 'inspection-'.Str::lower(Str::random(8)),
            'product_type' => 'physical', 'condition' => 'new', 'stock_quantity' => 0, 'track_inventory' => true,
            'status' => 'active', 'visibility' => 'public', 'published_at' => now(),
        ]);
        $item->update(['product_id' => $product->id]);
        $warehouse = \App\Models\Warehouse::create([
            'store_id' => $item->store_id, 'code' => 'INS-'.Str::upper(Str::random(5)), 'name' => 'Inspection',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        $service = app(OrderReturnService::class);
        $return = $service->create($order, $item, $buyer, '1.000', 'damaged', null);
        $service->review($return, $admin->id, 'approve', 'Approved');
        $service->confirmItemReceived($return->fresh(), $admin->id, 'Hold for inspection', 'quarantine', $warehouse->id);

        try {
            $service->queueRefund($return->fresh(), $admin->id, 'Premature refund');
            $this->fail('A quarantined item must be resolved before refund processing.');
        } catch (ValidationException) {
            $this->assertSame('quarantine', $return->fresh()->inventory_disposition);
        }

        $service->resolveQuarantine($return->fresh(), $admin->id, 'restock', 'Passed quality inspection');
        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertSame(0, (int) $warehouse->stocks()->firstOrFail()->quarantined_quantity);
        $this->assertSame('restock', $return->fresh()->inventory_disposition);
        $service->queueRefund($return->fresh(), $admin->id, 'Ready for refund review');
        $this->assertSame('refund_pending', $return->fresh()->status);
    }


    public function test_variant_return_restock_updates_variant_and_parent_aggregate_stock(): void
    {
        [$order, $item, $buyer, $admin] = $this->createDeliveredOrder();
        $product = \App\Models\Product::create([
            'store_id' => $item->store_id, 'name' => 'Variant return', 'slug' => 'variant-return-'.Str::lower(Str::random(8)),
            'product_type' => 'physical', 'condition' => 'new', 'stock_quantity' => 0, 'track_inventory' => true,
            'status' => 'active', 'visibility' => 'public', 'published_at' => now(),
        ]);
        $variant = \App\Models\ProductVariant::create([
            'product_id' => $product->id, 'sku' => 'RET-VAR-'.Str::upper(Str::random(5)),
            'name' => 'Blue / M', 'options' => ['color' => 'Blue', 'size' => 'M'],
            'stock_quantity' => 0, 'price_adjustment' => 0, 'is_active' => true,
        ]);
        $item->update(['product_id' => $product->id, 'product_variant_id' => $variant->id]);
        $warehouse = \App\Models\Warehouse::create([
            'store_id' => $item->store_id, 'code' => 'VAR-'.Str::upper(Str::random(5)), 'name' => 'Variant Returns',
            'is_default' => true, 'is_active' => true, 'timezone' => 'UTC',
        ]);
        $service = app(OrderReturnService::class);
        $return = $service->create($order, $item, $buyer, '1.000', 'not_as_described', null);
        $service->review($return, $admin->id, 'approve', 'Approved');
        $service->confirmItemReceived($return->fresh(), $admin->id, 'Variant inspected and saleable', 'restock', $warehouse->id);

        $this->assertSame(1, $variant->fresh()->stock_quantity);
        $this->assertSame(1, $product->fresh()->stock_quantity);
        $this->assertSame('variant:'.$variant->id, $warehouse->stocks()->firstOrFail()->stock_key);
    }


    public function test_completed_refunds_still_count_against_returnable_quantity(): void
    {
        [$order, $item, $buyer] = $this->createDeliveredOrder();
        $service = app(OrderReturnService::class);
        $first = $service->create($order, $item, $buyer, '1.000', 'damaged', null);
        $first->update(['status' => 'refunded']);

        try {
            $service->create($order, $item, $buyer, '0.001', 'other', null);
            $this->fail('A completed return must continue consuming the purchased quantity.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('order_return_requests', 1);
        }
    }

    private function createDeliveredOrder(): array
    {
        $buyer = User::create(['name' => 'Return Buyer', 'email' => 'return-buyer-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $seller = User::create(['name' => 'Return Seller', 'email' => 'return-seller-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $admin = User::create(['name' => 'Return Admin', 'email' => 'return-admin-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $vendor = VendorProfile::create(['user_id' => $seller->id, 'business_name' => 'Return Vendor', 'verification_status' => 'approved']);
        $store = Store::create(['vendor_profile_id' => $vendor->id, 'name' => 'Return Store', 'slug' => 'return-'.Str::lower(Str::random(8)), 'status' => 'active']);
        $order = Order::create([
            'order_number' => 'NX-'.Str::upper(Str::random(12)), 'user_id' => $buyer->id,
            'currency_code' => 'USD', 'status' => 'delivered', 'subtotal' => '100.000000000',
            'shipping_total' => '0.000000', 'tax_total' => '0.000000', 'grand_total' => '100.000000000',
            'idempotency_key' => (string) Str::uuid(), 'placed_at' => now()->subDay(),
        ]);
        $item = OrderItem::create([
            'order_id' => $order->id, 'store_id' => $store->id, 'product_name' => 'Returnable item',
            'quantity' => '1.000', 'unit_price' => '100.000000', 'line_total' => '100.000000000',
            'currency_code' => 'USD', 'inventory_reserved' => false,
        ]);
        VendorFulfillment::create(['order_id' => $order->id, 'store_id' => $store->id, 'status' => 'delivered', 'delivered_at' => now()]);
        $method = PaymentMethod::create(['code' => 'test-return', 'name' => 'Test payment', 'driver' => 'test', 'connection_status' => 'connected', 'is_active' => true]);
        PaymentAttempt::create([
            'order_id' => $order->id, 'payment_method_id' => $method->id,
            'attempt_number' => 'PAY-'.Str::upper(Str::random(12)), 'status' => 'succeeded',
            'amount' => '100.000000000', 'currency_code' => 'USD',
            'idempotency_key' => (string) Str::uuid(), 'confirmed_at' => now(),
        ]);
        return [$order, $item, $buyer, $admin];
    }
}
