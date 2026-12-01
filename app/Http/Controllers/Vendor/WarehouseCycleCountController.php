<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseCycleCount;
use App\Services\Inventory\WarehouseCycleCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class WarehouseCycleCountController extends Controller
{
    public function index(Request $request): View
    {
        $store = $this->approvedStore($request);
        return view('vendor.inventory.cycle-counts', [
            'store' => $store,
            'warehouses' => Warehouse::query()->where('store_id', $store->id)->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
            'products' => $store->products()->with('variants')->orderBy('name')->limit(300)->get(),
            'counts' => WarehouseCycleCount::query()->where('store_id', $store->id)->with('warehouse', 'lines.product', 'lines.variant')->latest()->limit(50)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where(fn ($query) => $query->where('store_id', $store->id)->where('is_active', true))],
            'reference' => ['required', 'string', 'max:50', Rule::unique('warehouse_cycle_counts', 'reference')->where('store_id', $store->id)],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        WarehouseCycleCount::query()->create([
            'store_id' => $store->id, 'warehouse_id' => $data['warehouse_id'],
            'reference' => strtoupper(trim($data['reference'])), 'status' => 'draft',
            'note' => $data['note'] ?? null, 'created_by' => $request->user()->id,
        ]);
        return back()->with('status', 'Cycle count draft created. Add physical counted quantities before completing it.');
    }

    public function addLine(Request $request, WarehouseCycleCount $count, WarehouseCycleCountService $service): RedirectResponse
    {
        $store = $this->approvedStore($request);
        abort_unless((int) $count->store_id === (int) $store->id, 404);
        $data = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('store_id', $store->id)],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'counted_quantity' => ['required', 'integer', 'min:0'],
        ]);
        $product = Product::query()->where('store_id', $store->id)->findOrFail($data['product_id']);
        $variant = null;
        if (! empty($data['product_variant_id'])) {
            $variant = ProductVariant::query()->where('product_id', $product->id)->findOrFail($data['product_variant_id']);
        } elseif ($product->variants()->exists()) {
            throw ValidationException::withMessages(['product_variant_id' => 'Select a variant for this product.']);
        }
        $service->addLine($count, $product, $variant, (int) $data['counted_quantity'], (int) $request->user()->id);
        return back()->with('status', 'Physical count saved. You can update the counted quantity while the count remains a draft.');
    }

    public function complete(Request $request, WarehouseCycleCount $count, WarehouseCycleCountService $service): RedirectResponse
    {
        $store = $this->approvedStore($request);
        abort_unless((int) $count->store_id === (int) $store->id, 404);
        $service->complete($count, (int) $request->user()->id);
        return back()->with('status', 'Cycle count completed. Stock variances were posted to warehouse and product inventory ledgers.');
    }

    private function approvedStore(Request $request)
    {
        $profile = $request->user()->vendorProfile;
        abort_unless($profile && $profile->verification_status === 'approved', 403);
        $store = $profile->stores()->where('status', 'active')->first();
        abort_unless($store, 403);
        return $store;
    }
}
