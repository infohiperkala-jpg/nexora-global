<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\InventoryMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductVariantController extends Controller
{
    public function index(Request $request, Product $product): View
    {
        $this->assertOwnsProduct($request, $product);
        return view('vendor.products.variants', ['product' => $product->load('variants')]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        $this->assertOwnsProduct($request, $product);
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', Rule::unique('product_variants', 'sku')->where('product_id', $product->id)],
            'name' => ['required', 'string', 'max:190'],
            'options' => ['required', 'array', 'min:1', 'max:20'],
            'options.*' => ['required', 'string', 'max:100'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'price_adjustment' => ['nullable', 'numeric', 'between:-999999999,999999999'],
        ]);

        DB::transaction(function () use ($request, $product, $data): void {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $variant = $locked->variants()->create([
                'sku' => strtoupper(trim($data['sku'])),
                'name' => trim($data['name']),
                'options' => $data['options'],
                'stock_quantity' => (int) $data['stock_quantity'],
                'price_adjustment' => $data['price_adjustment'] ?? 0,
                'is_active' => true,
            ]);
            $before = (int) $locked->stock_quantity;
            $after = $before + (int) $variant->stock_quantity;
            $locked->forceFill(['stock_quantity' => $after])->save();
            if ($variant->stock_quantity > 0) {
                InventoryMovement::query()->create([
                    'product_id' => $locked->id,
                    'product_variant_id' => $variant->id,
                    'movement_type' => 'variant_opening',
                    'quantity_change' => $variant->stock_quantity,
                    'quantity_before' => 0,
                    'quantity_after' => $variant->stock_quantity,
                    'reference_type' => 'product_variant',
                    'reference_id' => $variant->id,
                    'actor_user_id' => $request->user()->id,
                    'note' => 'Initial variant stock.',
                ]);
            }
        });

        return back()->with('status', 'Product variant created.');
    }

    public function update(Request $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        $this->assertOwnsProduct($request, $product);
        abort_unless($variant->product_id === $product->id, 404);
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', Rule::unique('product_variants', 'sku')->where('product_id', $product->id)->ignore($variant->id)],
            'name' => ['required', 'string', 'max:190'],
            'options' => ['required', 'array', 'min:1', 'max:20'],
            'options.*' => ['required', 'string', 'max:100'],
            'price_adjustment' => ['nullable', 'numeric', 'between:-999999999,999999999'],
            'is_active' => ['required', 'boolean'],
        ]);
        $variant->update([
            'sku' => strtoupper(trim($data['sku'])),
            'name' => trim($data['name']),
            'options' => $data['options'],
            'price_adjustment' => $data['price_adjustment'] ?? 0,
            'is_active' => (bool) $data['is_active'],
        ]);

        return back()->with('status', 'Product variant updated.');
    }

    private function assertOwnsProduct(Request $request, Product $product): void
    {
        abort_unless($product->store_id === $request->user()->vendorProfile?->store?->id, 404);
    }
}
