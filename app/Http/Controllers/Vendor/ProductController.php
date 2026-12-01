<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\CategoryAttributeDefinition;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\PlatformCurrency;
use App\Models\ProductPrice;
use App\Services\Inventory\InventoryMovementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $store = $this->approvedStore($request);

        return view('vendor.products.index', [
            'products' => $store->products()->with('prices', 'images')->latest()->paginate(15),
        ]);
    }

    public function create(Request $request): View
    {
        $this->approvedStore($request);

        return view('vendor.products.form', [
            'product' => new Product(),
            'categories' => Category::query()->with('attributeDefinitions')->where('status', 'active')->orderBy('sort_order')->orderBy('name')->get(),
            'currencies' => PlatformCurrency::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('code')->get(),
            'mode' => 'create',
        ]);
    }

    public function store(Request $request, InventoryMovementService $inventory): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $this->validated($request);

        $product = DB::transaction(function () use ($request, $store, $data, $inventory): Product {
            $product = $store->products()->create([
                ...$data['product'],
                'slug' => $this->uniqueSlug($store->id, $data['product']['name']),
                'attributes' => $data['attributes'],
                'status' => 'pending_review',
                'visibility' => 'public',
            ]);

            $inventory->recordOpening($product, (int) $request->user()->id);
            $this->savePrices($product, $data['prices']);
            $this->saveImages($request, $product);

            return $product;
        });

        return redirect()->route('vendor.products.index')
            ->with('status', 'Product submitted for review. It will appear in the public catalog after approval.');
    }

    public function edit(Request $request, Product $product): View
    {
        $this->assertOwnsProduct($request, $product);
        $product->load('prices', 'images');

        return view('vendor.products.form', [
            'product' => $product,
            'categories' => Category::query()->with('attributeDefinitions')->where('status', 'active')->orderBy('sort_order')->orderBy('name')->get(),
            'currencies' => PlatformCurrency::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('code')->get(),
            'mode' => 'edit',
        ]);
    }

    public function update(Request $request, Product $product, InventoryMovementService $inventory): RedirectResponse
    {
        $this->assertOwnsProduct($request, $product);
        $data = $this->validated($request, $product);

        DB::transaction(function () use ($request, $product, $data, $inventory): void {
            $stockTarget = (int) $data['product']['stock_quantity'];
            if ($product->variants()->exists() && $stockTarget !== (int) $product->stock_quantity) {
                throw ValidationException::withMessages(['stock_quantity' => 'Manage stock through product variants; aggregate stock cannot be edited directly.']);
            }
            $stockNote = trim((string) ($data['stock_adjustment_note'] ?? ''));
            if ($stockTarget !== (int) $product->stock_quantity && trim($stockNote) === '') {
                throw ValidationException::withMessages(['stock_adjustment_note' => 'A reason is required when changing stock.']);
            }
            unset($data['product']['stock_quantity']);
            $product->update([
                ...$data['product'],
                'attributes' => $data['attributes'],
                'status' => 'pending_review',
            ]);

            $inventory->setStock($product, $stockTarget, (int) $request->user()->id, $stockNote);
            $product->prices()->delete();
            $this->savePrices($product, $data['prices']);
            $this->saveImages($request, $product);
        });

        return redirect()->route('vendor.products.index')
            ->with('status', 'Product changes saved and submitted for review.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->assertOwnsProduct($request, $product);
        foreach ($product->images as $image) {
            if (str_starts_with($image->path, 'uploads/products/')) {
                $file = public_path($image->path);
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
        $product->delete();

        return back()->with('status', 'Product deleted.');
    }

    private function approvedStore(Request $request)
    {
        $profile = $request->user()->vendorProfile;

        abort_unless($profile && $profile->verification_status === 'approved', 403, 'An approved vendor profile is required.');
        $store = $profile->stores()->where('status', 'active')->first();

        abort_unless($store, 403, 'Your store is not active yet.');

        return $store;
    }

    private function assertOwnsProduct(Request $request, Product $product): void
    {
        $store = $this->approvedStore($request);
        abort_unless((int) $product->store_id === (int) $store->id, 404);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $skuRule = Rule::unique('products', 'sku')->where('store_id', $this->approvedStore($request)->id);
        if ($product) {
            $skuRule->ignore($product->id);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where(fn ($query) => $query->where('status', 'active'))],
            'sku' => ['nullable', 'string', 'max:100', $skuRule],
            'product_type' => ['required', 'in:physical,digital,service'],
            'condition' => ['required', 'in:new,used,refurbished'],
            'short_description' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:30000'],
            'stock_quantity' => ['required', 'integer', 'min:0'],
            'stock_adjustment_note' => ['nullable', 'string', 'max:255'],
            'track_inventory' => ['nullable', 'boolean'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'attributes' => ['nullable', 'array'],
            'attributes_json' => ['nullable', 'string', 'max:12000'],
            'prices' => ['required', 'array', 'min:1', 'max:10'],
            'prices.*.currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/', Rule::exists('platform_currencies', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'prices.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'prices.*.compare_at_amount' => ['nullable', 'numeric', 'gt:0'],
            'images' => ['nullable', 'array', 'max:8'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $attributes = [];
        $category = ! empty($data['category_id'])
            ? Category::query()->with('attributeDefinitions')->find($data['category_id'])
            : null;

        if ($category) {
            foreach ($category->attributeDefinitions->where('is_visible', true) as $definition) {
                $key = 'attributes.'.$definition->code;
                $value = $request->input($key);

                if ($definition->field_type === 'boolean') {
                    $value = $request->boolean($key);
                }

                if ($definition->is_required && ($value === null || $value === '' || $value === [] || ($definition->field_type === 'boolean' && $value !== true))) {
                    throw ValidationException::withMessages([$key => $definition->label.' is required.']);
                }

                if ($value !== null && $value !== '') {
                    if ($definition->field_type === 'text' && (! is_string($value) || mb_strlen($value) > 500)) {
                        throw ValidationException::withMessages([$key => $definition->label.' must be text up to 500 characters.']);
                    }
                    if ($definition->field_type === 'number') {
                        if (! is_numeric($value)) {
                            throw ValidationException::withMessages([$key => $definition->label.' must be numeric.']);
                        }
                        $value = str_contains((string) $value, '.') ? (float) $value : (int) $value;
                    }
                    if ($definition->field_type === 'select' && ! in_array((string) $value, $definition->options ?? [], true)) {
                        throw ValidationException::withMessages([$key => 'Choose a valid '.$definition->label.' option.']);
                    }
                    if ($definition->field_type === 'multiselect') {
                        if (! is_array($value) || count(array_diff($value, $definition->options ?? [])) > 0) {
                            throw ValidationException::withMessages([$key => 'Choose valid options for '.$definition->label.'.']);
                        }
                    }
                    $attributes[$definition->code] = $value;
                } elseif ($definition->field_type === 'boolean') {
                    $attributes[$definition->code] = false;
                }
            }
        }

        if (! empty($data['attributes_json'])) {
            $extraAttributes = json_decode($data['attributes_json'], true);
            if (! is_array($extraAttributes) || array_is_list($extraAttributes)) {
                throw ValidationException::withMessages([
                    'attributes_json' => 'Additional attributes must be a JSON object containing key/value pairs.',
                ]);
            }
            $attributes = array_merge($extraAttributes, $attributes);
        }

        $prices = array_values($data['prices']);
        $currencies = array_column($prices, 'currency_code');
        if (count($currencies) !== count(array_unique($currencies))) {
            throw ValidationException::withMessages([
                'prices' => 'Each currency may appear only once for a product.',
            ]);
        }

        return [
            'product' => [
                'name' => $data['name'],
                'category_id' => $data['category_id'] ?? null,
                'sku' => $data['sku'] ?? null,
                'product_type' => $data['product_type'],
                'condition' => $data['condition'],
                'short_description' => $data['short_description'] ?? null,
                'description' => $data['description'] ?? null,
                'stock_quantity' => $data['stock_quantity'],
                'track_inventory' => $request->boolean('track_inventory'),
                'weight_kg' => $data['weight_kg'] ?? null,
            ],
            'attributes' => $attributes,
            'prices' => $prices,
            'stock_adjustment_note' => $data['stock_adjustment_note'] ?? null,
        ];
    }

    private function savePrices(Product $product, array $prices): void
    {
        foreach ($prices as $index => $price) {
            $product->prices()->create([
                'currency_code' => strtoupper($price['currency_code']),
                'amount' => $price['amount'],
                'compare_at_amount' => $price['compare_at_amount'] ?? null,
                'is_default' => $index === 0,
            ]);
        }
    }

    private function saveImages(Request $request, Product $product): void
    {
        $directory = public_path('uploads/products');
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new \RuntimeException('Product image directory could not be created.');
        }

        $nextSort = (int) $product->images()->count();
        foreach ($request->file('images', []) as $image) {
            $filename = Str::uuid().'.'.$image->extension();
            $image->move($directory, $filename);

            ProductImage::create([
                'product_id' => $product->id,
                'disk' => 'public',
                'path' => 'uploads/products/'.$filename,
                'alt_text' => $product->name,
                'sort_order' => $nextSort++,
                'is_primary' => ! $product->images()->exists(),
            ]);
        }
    }

    private function uniqueSlug(int $storeId, string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $counter = 2;

        while (Product::query()->where('store_id', $storeId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
