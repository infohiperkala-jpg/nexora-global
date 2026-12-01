<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\AccountingJournal;
use App\Models\InventoryAccountMapping;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReceivingTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user=User::query()->create(['name'=>'Receiving Vendor','email'=>'receiving-vendor@example.test','password'=>'secret-password']);
        $user->roles()->attach(Role::query()->where('slug','vendor')->value('id'));
        $profile=VendorProfile::query()->create(['user_id'=>$user->id,'business_name'=>'Receiving Vendor','verification_status'=>'approved']);
        $store=Store::query()->create(['vendor_profile_id'=>$profile->id,'name'=>'Receiving Store','slug'=>'receiving-store','status'=>'active']);
        $product=$store->products()->create(['name'=>'Received Item','slug'=>'received-item','sku'=>'RCV-1','product_type'=>'physical','condition'=>'new','stock_quantity'=>4,'track_inventory'=>true,'status'=>'active','visibility'=>'public','published_at'=>now()]);
        $warehouse=Warehouse::query()->create(['store_id'=>$store->id,'code'=>'RCV','name'=>'Receiving Warehouse','is_default'=>true,'is_active'=>true,'timezone'=>'UTC']);
        $year=AccountingFiscalYear::query()->create(['code'=>'FY-2026','name'=>'FY 2026','base_currency_code'=>'USD','starts_on'=>'2026-01-01','ends_on'=>'2026-12-31','status'=>'open']);
        AccountingPeriod::query()->create(['fiscal_year_id'=>$year->id,'code'=>'2026-12','name'=>'December 2026','starts_on'=>'2026-12-01','ends_on'=>'2026-12-31','status'=>'open']);
        $inventory=AccountingAccount::query()->create(['code'=>'1400','name'=>'Inventory','account_class'=>'asset','normal_balance'=>'debit','level'=>1,'allows_posting'=>true,'is_active'=>true]);
        $grni=AccountingAccount::query()->create(['code'=>'2100','name'=>'Goods Received Not Invoiced','account_class'=>'liability','normal_balance'=>'credit','level'=>1,'allows_posting'=>true,'is_active'=>true]);
        InventoryAccountMapping::query()->create(['store_id'=>$store->id,'inventory_account_id'=>$inventory->id,'grni_account_id'=>$grni->id,'created_by'=>$user->id,'updated_by'=>$user->id]);
        return [$user,$store,$product,$warehouse];
    }

    private function order(array $fixture, int $quantity=10): array
    {
        [$user,$store,$product,$warehouse]=$fixture;
        $this->actingAs($user)->post(route('vendor.purchasing.suppliers.store'),['name'=>'Acme Supply','code'=>'ACME','currency_code'=>'EUR'])->assertRedirect();
        $supplier=\App\Models\Supplier::query()->where('store_id',$store->id)->firstOrFail();
        $this->post(route('vendor.purchasing.orders.store'),[
            'supplier_id'=>$supplier->id,'reference'=>'PO-100','ordered_at'=>now()->toDateString(),
            'exchange_rate_to_base'=>'1.100000000000','lines'=>[['product_id'=>$product->id,'ordered_quantity'=>$quantity,'unit_cost'=>'2.500000']],
        ])->assertRedirect();
        $order=\App\Models\PurchaseOrder::query()->where('reference','PO-100')->firstOrFail();
        $this->post(route('vendor.purchasing.orders.approve',$order))->assertRedirect();
        return [$order,$order->lines()->firstOrFail()];
    }

    public function test_posted_partial_receipt_updates_stock_and_keeps_order_open(): void
    {
        $fixture=$this->fixture(); [$user,$store,$product,$warehouse]=$fixture;
        [$order,$line]=$this->order($fixture);
        $this->post(route('vendor.purchasing.receipts.store'),[
            'purchase_order_id'=>$order->id,'warehouse_id'=>$warehouse->id,'reference'=>'GR-100','received_at'=>now()->toDateString(),
            'lines'=>[['purchase_order_line_id'=>$line->id,'received_quantity'=>4]],
        ])->assertRedirect();
        $receipt=\App\Models\PurchaseReceipt::query()->where('reference','GR-100')->firstOrFail();
        $this->post(route('vendor.purchasing.receipts.post',$receipt))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(8,(int)$product->fresh()->stock_quantity);
        $this->assertSame(4,(int)$warehouse->stocks()->value('quantity'));
        $this->assertSame('2.750000000', (string) $warehouse->stocks()->value('average_unit_cost'));
        $this->assertDatabaseHas('inventory_valuation_layers', ['purchase_receipt_id'=>$receipt->id,'quantity'=>4,'currency_code'=>'EUR','base_currency_code'=>'USD','base_total_cost'=>'11.000000000']);
        $journal=AccountingJournal::query()->where('source_type','purchase_receipt')->where('source_id',$receipt->id)->with('lines')->firstOrFail();
        $this->assertSame('posted',$journal->status);
        $this->assertSame('10.000000000',(string)$journal->lines->where('debit','>','0')->first()->debit);
        $this->assertSame('11.000000000',(string)$journal->lines->where('base_debit','>','0')->first()->base_debit);
        $this->assertSame(2,$journal->lines->count());
        $this->assertSame('2.750000000', (string) $warehouse->stocks()->value('average_unit_cost'));
        $this->assertDatabaseHas('inventory_valuation_layers', ['purchase_receipt_id'=>$receipt->id,'quantity'=>4,'currency_code'=>'EUR','base_currency_code'=>'USD','base_total_cost'=>'11.000000000']);
        $this->assertSame(4,(int)$line->fresh()->received_quantity);
        $this->assertSame('partially_received',$order->fresh()->status);
        $this->assertDatabaseHas('inventory_movements',['reference_type'=>'purchase_receipt','reference_id'=>$receipt->id,'quantity_change'=>4]);
        $this->post(route('vendor.purchasing.receipts.post',$receipt))->assertSessionHasErrors('receipt');
        $this->assertSame(8,(int)$product->fresh()->stock_quantity);
    }

    public function test_receipt_cannot_exceed_remaining_purchase_order_quantity(): void
    {
        $fixture=$this->fixture(); [$user,$store,$product,$warehouse]=$fixture;
        [$order,$line]=$this->order($fixture,5);
        $this->post(route('vendor.purchasing.receipts.store'),[
            'purchase_order_id'=>$order->id,'warehouse_id'=>$warehouse->id,'reference'=>'GR-101','received_at'=>now()->toDateString(),
            'lines'=>[['purchase_order_line_id'=>$line->id,'received_quantity'=>6]],
        ])->assertSessionHasErrors('lines');
        $this->assertDatabaseMissing('purchase_receipts',['reference'=>'GR-101']);
    }

    public function test_receiving_all_remaining_quantity_closes_purchase_order(): void
    {
        $fixture=$this->fixture(); [$user,$store,$product,$warehouse]=$fixture;
        [$order,$line]=$this->order($fixture,3);
        $this->post(route('vendor.purchasing.receipts.store'),[
            'purchase_order_id'=>$order->id,'warehouse_id'=>$warehouse->id,'reference'=>'GR-102','received_at'=>now()->toDateString(),
            'lines'=>[['purchase_order_line_id'=>$line->id,'received_quantity'=>3]],
        ])->assertRedirect();
        $receipt=\App\Models\PurchaseReceipt::query()->where('reference','GR-102')->firstOrFail();
        $this->post(route('vendor.purchasing.receipts.post',$receipt))->assertRedirect();
        $this->assertSame('received',$order->fresh()->status);
        $this->assertSame(7,(int)$product->fresh()->stock_quantity);
    }
}
