<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseReceipt;
use App\Models\PlatformCurrency;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Services\Accounting\SupplierInvoiceMatchingService;
use App\Models\Warehouse;
use App\Services\Inventory\PurchaseReceivingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class PurchaseReceivingController extends Controller
{
    public function index(Request $request): View
    {
        $store = $this->approvedStore($request);
        return view('vendor.inventory.purchasing', [
            'store' => $store,
            'suppliers' => Supplier::query()->where('store_id', $store->id)->where('is_active', true)->orderBy('name')->get(),
            'products' => $store->products()->with('variants')->orderBy('name')->limit(300)->get(),
            'warehouses' => Warehouse::query()->where('store_id', $store->id)->where('is_active', true)->orderByDesc('is_default')->get(),
            'orders' => PurchaseOrder::query()->where('store_id', $store->id)->with('supplier', 'lines.product', 'lines.variant')->latest()->limit(50)->get(),
            'receipts' => PurchaseReceipt::query()->where('store_id', $store->id)->with('purchaseOrder.supplier', 'warehouse', 'lines.purchaseOrderLine.product')->latest()->limit(50)->get(),
            'supplierInvoices' => SupplierInvoice::query()->where('store_id', $store->id)->with('supplier','purchaseOrder','lines.purchaseOrderLine.product')->latest()->limit(50)->get(),
        ]);
    }

    public function storeSupplier(Request $request): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $request->validate([
            'name' => ['required','string','max:180'], 'code' => ['required','string','max:50',Rule::unique('suppliers','code')->where('store_id',$store->id)],
            'email' => ['nullable','email','max:190'], 'phone' => ['nullable','string','max:50'],
            'tax_reference' => ['nullable','string','max:100'], 'currency_code' => ['required','string','size:3'],
            'address' => ['nullable','string','max:4000'],
        ]);
        Supplier::query()->create(['store_id'=>$store->id,...$data,'code'=>strtoupper(trim($data['code'])),'currency_code'=>strtoupper($data['currency_code']),'is_active'=>true]);
        return back()->with('status','Supplier created.');
    }

    public function storeOrder(Request $request): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $request->validate([
            'supplier_id' => ['required','integer',Rule::exists('suppliers','id')->where('store_id',$store->id)->where('is_active',true)],
            'reference' => ['required','string','max:50',Rule::unique('purchase_orders','reference')->where('store_id',$store->id)],
            'ordered_at' => ['required','date'], 'expected_at' => ['nullable','date','after_or_equal:ordered_at'],
            'note' => ['nullable','string','max:2000'],
            'exchange_rate_to_base' => ['nullable','numeric','gt:0','decimal:0,12'],
            'lines' => ['required','array','min:1','max:100'],
            'lines.*.product_id' => ['required','integer',Rule::exists('products','id')->where('store_id',$store->id)],
            'lines.*.product_variant_id' => ['nullable','integer','exists:product_variants,id'],
            'lines.*.ordered_quantity' => ['required','integer','min:1'],
            'lines.*.unit_cost' => ['required','numeric','min:0','decimal:0,6'],
        ]);
        DB::transaction(function () use ($request,$store,$data): void {
            $supplier = Supplier::query()->where('store_id',$store->id)->findOrFail($data['supplier_id']);
            $baseCurrency = PlatformCurrency::query()->where('is_default', true)->where('is_active', true)->first();
            if (! $baseCurrency) {
                throw ValidationException::withMessages(['currency' => 'Configure an active platform base currency before creating purchase orders.']);
            }
            $rate = strtoupper($supplier->currency_code) === strtoupper($baseCurrency->code)
                ? '1.000000000000'
                : ($data['exchange_rate_to_base'] ?? null);
            if ($rate === null || (float) $rate <= 0) {
                throw ValidationException::withMessages(['exchange_rate_to_base' => 'Enter the approved transaction-to-base exchange rate for this purchase order.']);
            }
            $order = PurchaseOrder::query()->create([
                'store_id'=>$store->id,'supplier_id'=>$supplier->id,'reference'=>strtoupper(trim($data['reference'])),
                'status'=>'draft','currency_code'=>$supplier->currency_code,'base_currency_code'=>$baseCurrency->code,
                'exchange_rate_to_base'=>$rate,'ordered_at'=>$data['ordered_at'],
                'expected_at'=>$data['expected_at'] ?? null,'note'=>$data['note'] ?? null,'created_by'=>$request->user()->id,
            ]);
            $seen=[];
            foreach ($data['lines'] as $item) {
                $product=Product::query()->where('store_id',$store->id)->findOrFail($item['product_id']);
                $variant=null;
                if (!empty($item['product_variant_id'])) $variant=ProductVariant::query()->where('product_id',$product->id)->findOrFail($item['product_variant_id']);
                elseif ($product->variants()->exists()) throw ValidationException::withMessages(['lines'=>'Select a variant for '.$product->name.'.']);
                $key=$variant ? 'variant:'.$variant->id : 'product:'.$product->id;
                if(isset($seen[$key])) throw ValidationException::withMessages(['lines'=>'A product or variant can appear only once in an order.']);
                $seen[$key]=true;
                $order->lines()->create(['product_id'=>$product->id,'product_variant_id'=>$variant?->id,'stock_key'=>$key,
                    'ordered_quantity'=>$item['ordered_quantity'],'received_quantity'=>0,'unit_cost'=>$item['unit_cost']]);
            }
        },3);
        return back()->with('status','Purchase order draft created. Review and approve it before receiving goods.');
    }

    public function approve(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $store=$this->approvedStore($request);
        abort_unless((int)$order->store_id===(int)$store->id,404);
        DB::transaction(function () use($request,$order): void {
            $locked=PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->with('lines')->firstOrFail();
            if($locked->status!=='draft' || $locked->lines->isEmpty()) throw ValidationException::withMessages(['order'=>'Only a non-empty draft purchase order can be approved.']);
            $locked->update(['status'=>'approved','approved_by'=>$request->user()->id,'approved_at'=>now()]);
        },3);
        return back()->with('status','Purchase order approved for receiving.');
    }

    public function storeReceipt(Request $request): RedirectResponse
    {
        $store=$this->approvedStore($request);
        $data=$request->validate([
            'purchase_order_id'=>['required','integer',Rule::exists('purchase_orders','id')->where('store_id',$store->id)],
            'warehouse_id'=>['required','integer',Rule::exists('warehouses','id')->where(fn($q)=>$q->where('store_id',$store->id)->where('is_active',true))],
            'reference'=>['required','string','max:50',Rule::unique('purchase_receipts','reference')->where('store_id',$store->id)],
            'received_at'=>['required','date'],'note'=>['nullable','string','max:2000'],
            'lines'=>['required','array','min:1','max:100'],
            'lines.*.purchase_order_line_id'=>['required','integer','exists:purchase_order_lines,id'],
            'lines.*.received_quantity'=>['required','integer','min:1'],
        ]);
        DB::transaction(function () use($request,$store,$data): void {
            $order=PurchaseOrder::query()->where('store_id',$store->id)->whereKey($data['purchase_order_id'])->firstOrFail();
            if(!in_array($order->status,['approved','partially_received'],true)) throw ValidationException::withMessages(['purchase_order_id'=>'Choose an approved order with outstanding quantities.']);
            $receipt=PurchaseReceipt::query()->create(['store_id'=>$store->id,'purchase_order_id'=>$order->id,'warehouse_id'=>$data['warehouse_id'],
                'reference'=>strtoupper(trim($data['reference'])),'status'=>'draft','received_at'=>$data['received_at'],
                'note'=>$data['note']??null,'created_by'=>$request->user()->id]);
            $seen=[];
            foreach($data['lines'] as $item){
                $line=PurchaseOrderLine::query()->where('purchase_order_id',$order->id)->findOrFail($item['purchase_order_line_id']);
                if(isset($seen[$line->id])) throw ValidationException::withMessages(['lines'=>'Each order line can appear only once per receipt.']);
                $seen[$line->id]=true;
                if((int)$line->received_quantity+(int)$item['received_quantity']>(int)$line->ordered_quantity) throw ValidationException::withMessages(['lines'=>'Receipt quantity exceeds remaining ordered quantity for '.$line->product()->value('name').'.']);
                $receipt->lines()->create(['purchase_order_line_id'=>$line->id,'received_quantity'=>$item['received_quantity']]);
            }
        },3);
        return back()->with('status','Goods receipt draft created. Post it to update warehouse and product stock.');
    }

    public function storeSupplierInvoice(Request $request, SupplierInvoiceMatchingService $service): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $request->validate([
            'purchase_order_id' => ['required','integer',Rule::exists('purchase_orders','id')->where('store_id',$store->id)],
            'supplier_invoice_number' => ['required','string','max:80'],
            'invoice_date' => ['required','date'],
            'due_date' => ['nullable','date','after_or_equal:invoice_date'],
            'exchange_rate_to_base' => ['required','numeric','gt:0','decimal:0,12'],
            'lines' => ['required','array','min:1','max:100'],
            'lines.*.purchase_order_line_id' => ['required','integer','exists:purchase_order_lines,id'],
            'lines.*.invoiced_quantity' => ['required','integer','min:1'],
            'lines.*.unit_cost' => ['required','numeric','gt:0','decimal:0,9'],
        ]);
        $order = PurchaseOrder::query()->where('store_id',$store->id)->findOrFail($data['purchase_order_id']);
        $service->createDraft([
            'purchase_order_id' => $order->id,
            'supplier_invoice_number' => $data['supplier_invoice_number'],
            'currency_code' => $order->currency_code,
            'invoice_date' => $data['invoice_date'],
            'due_date' => $data['due_date'] ?? null,
            'exchange_rate_to_base' => $data['exchange_rate_to_base'],
        ], $data['lines'], (int) $request->user()->id);

        return back()->with('status','Supplier invoice draft submitted for admin matching and accounting review.');
    }

    public function postReceipt(Request $request, PurchaseReceipt $receipt, PurchaseReceivingService $service): RedirectResponse
    {
        $store=$this->approvedStore($request);
        abort_unless((int)$receipt->store_id===(int)$store->id,404);
        $service->post($receipt,(int)$request->user()->id);
        return back()->with('status','Goods receipt posted. Warehouse and global inventory ledgers have been updated.');
    }

    private function approvedStore(Request $request)
    {
        $profile=$request->user()->vendorProfile;
        abort_unless($profile && $profile->verification_status==='approved',403);
        $store=$profile->stores()->where('status','active')->first();
        abort_unless($store,403);
        return $store;
    }
}
