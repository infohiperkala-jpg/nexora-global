<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\InventoryMovement;
use App\Services\Inventory\InventoryMovementService;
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
        return view('vendor.products.variants', ['product' => $product->load(['variants.warehouseStocks.warehouse', 'variants.inventoryMovements'])]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        $this->assertOwnsProduct($request, $product);
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', Rule::unique('product_variants', 'sku')->where('product_id', $product->id)],
            'name' => ['required', 'string', 'max:190'],
            'options' => ['required', 'array', 'min:1', 'max:20'],
            'options.*' => ['nullable', 'string', 'max:100'],
            'extra_options' => ['nullable', 'array', 'max:10'],
            'extra_options.*.key' => ['nullable', 'string', 'max:50'],
            'extra_options.*.value' => ['nullable', 'string', 'max:100'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'price_adjustment' => ['nullable', 'numeric', 'between:-999999999,999999999'],
        ]);
        $data['options'] = $this->normalizeOptions(array_merge($data['options'] ?? [], $this->extraOptions($data['extra_options'] ?? [])));
        $imagePath = $request->file('image')?->store('product-variants', 'public');

        DB::transaction(function () use ($request, $product, $data, $imagePath): void {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $variant = $locked->variants()->create([
                'sku' => strtoupper(trim($data['sku'])),
                'name' => trim($data['name']),
                'options' => $data['options'],
                'image_path' => $imagePath,
                'stock_quantity' => (int) $data['stock_quantity'],
                'price_adjustment' => $data['price_adjustment'] ?? 0,
                'is_active' => true,
            ]);
            $before = (int) $locked->stock_quantity;
            $hadVariants = $locked->variants()->where('id', '<>', $variant->id)->exists();
            $after = $hadVariants ? $before + (int) $variant->stock_quantity : (int) $variant->stock_quantity;
            $locked->forceFill(['stock_quantity' => $after])->save();
            if (! $hadVariants && $before > 0) {
                InventoryMovement::query()->create([
                    'product_id' => $locked->id,
                    'movement_type' => 'variant_stock_conversion',
                    'quantity_change' => -$before,
                    'quantity_before' => $before,
                    'quantity_after' => 0,
                    'reference_type' => 'product_variant_setup',
                    'reference_id' => $variant->id,
                    'actor_user_id' => $request->user()->id,
                    'note' => 'Existing product-level stock moved into variant-managed inventory; opening stock is now controlled by variants.',
                ]);
            }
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

    public function update(Request $request, Product $product, ProductVariant $variant, InventoryMovementService $inventory): RedirectResponse
    {
        $this->assertOwnsProduct($request, $product);
        abort_unless($variant->product_id === $product->id, 404);
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:100', Rule::unique('product_variants', 'sku')->where('product_id', $product->id)->ignore($variant->id)],
            'name' => ['required', 'string', 'max:190'],
            'options' => ['required', 'array', 'min:1', 'max:20'],
            'options.*' => ['nullable', 'string', 'max:100'],
            'extra_options' => ['nullable', 'array', 'max:10'],
            'extra_options.*.key' => ['nullable', 'string', 'max:50'],
            'extra_options.*.value' => ['nullable', 'string', 'max:100'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:5120'],
            'price_adjustment' => ['nullable', 'numeric', 'between:-999999999,999999999'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'stock_note' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['options'] = $this->normalizeOptions(array_merge($data['options'] ?? [], $this->extraOptions($data['extra_options'] ?? [])));
        $imagePath = $request->file('image')?->store('product-variants', 'public');

        DB::transaction(function () use ($request, $product, $variant, $data, $inventory, $imagePath): void {
        $stockTarget = (int) $data['stock_quantity'];
        if ($stockTarget !== (int) $variant->stock_quantity && trim((string) ($data['stock_note'] ?? '')) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['stock_note' => 'A reason is required when changing variant stock.']);
        }
        $inventory->setVariantStock($product, $variant, $stockTarget, (int) $request->user()->id, (string) ($data['stock_note'] ?? ''));
        $variant->update([
            'sku' => strtoupper(trim($data['sku'])),
            'name' => trim($data['name']),
            'options' => $data['options'],
            'image_path' => $imagePath ?? $variant->image_path,
            'price_adjustment' => $data['price_adjustment'] ?? 0,
            'is_active' => (bool) $data['is_active'],
        ]);
        });

        return back()->with('status', 'Product variant updated.');
    }

    private function extraOptions(array $rows): array
    {
        $options = [];
        foreach ($rows as $row) {
            $key = strtolower(trim((string) ($row['key'] ?? '')));
            $value = trim((string) ($row['value'] ?? ''));
            if ($key === '' || $value === '') {
                continue;
            }
            if (! preg_match('/^[a-z][a-z0-9_ -]{0,49}$/', $key)) {
                throw \\Illuminate\\Validation\\ValidationException::withMessages([
                    'extra_options' => 'Option keys may contain letters, numbers, spaces, underscores, and hyphens.',
                ]);
            }
            $options[$key] = $value;
        }

        return $options;
    }

    private function normalizeOptions(array $options): array
    {
        $normalized = [];
        foreach ($options as $key => $value) {
            if (! is_string($value) || trim($value) === '') {
                continue;
            }
            $normalized[$key] = trim($value);
        }

        if ($normalized === []) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'options' => 'At least one product option, such as color, size, or model, is required.',
            ]);
        }

        return $normalized;
    }

    private function assertOwnsProduct(Request $request, Product $product): void
    {
        $storeIds = $request->user()->vendorProfile?->stores()->where('status', 'active')->pluck('id') ?? collect();
        abort_unless($storeIds->contains((int) $product->store_id), 404);
    }
}
