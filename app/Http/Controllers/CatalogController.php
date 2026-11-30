<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', 'in:price_low,price_high,oldest,newest'],
        ]);

        if (($request->filled('min_price') || $request->filled('max_price') || in_array($request->query('sort'), ['price_low', 'price_high'], true)) && ! $request->filled('currency')) {
            throw ValidationException::withMessages([
                'currency' => 'Select a currency before filtering or sorting by price. Different currencies are not directly comparable.',
            ]);
        }

        $locale = app()->getLocale();
        $query = Product::query()
            ->published()
            ->with(['store.vendorProfile', 'category.translations', 'images', 'prices', 'translations'])
            ->when($request->filled('q'), function ($builder) use ($request): void {
                $term = trim((string) $request->query('q'));
                $builder->where(function ($nested) use ($term): void {
                    $nested->where('name', 'like', '%'.$term.'%')
                        ->orWhere('sku', 'like', '%'.$term.'%')
                        ->orWhere('short_description', 'like', '%'.$term.'%');
                });
            })
            ->when($request->filled('category'), function ($builder) use ($request): void {
                $builder->whereIn('category_id', $this->categoryTreeIds((int) $request->query('category')));
            })
            ->when($request->filled('currency'), function ($builder) use ($request): void {
                $builder->whereHas('prices', fn ($prices) => $prices->where('currency_code', strtoupper((string) $request->query('currency'))));
            })
            ->when($request->filled('min_price') || $request->filled('max_price'), function ($builder) use ($request): void {
                $builder->whereHas('prices', function ($prices) use ($request): void {
                    if ($request->filled('currency')) {
                        $prices->where('currency_code', strtoupper((string) $request->query('currency')));
                    }
                    if ($request->filled('min_price')) {
                        $prices->where('amount', '>=', (float) $request->query('min_price'));
                    }
                    if ($request->filled('max_price')) {
                        $prices->where('amount', '<=', (float) $request->query('max_price'));
                    }
                });
            });

        if ($request->query('sort') === 'price_low' || $request->query('sort') === 'price_high') {
            $direction = $request->query('sort') === 'price_high' ? 'desc' : 'asc';
            $priceSubquery = ProductPrice::query()
                ->select('amount')
                ->whereColumn('product_id', 'products.id')
                ->when($request->filled('currency'), fn ($prices) => $prices->where('currency_code', strtoupper((string) $request->query('currency'))))
                ->orderBy('amount', $direction)
                ->limit(1);
            $query->orderBy($priceSubquery, $direction);
        } elseif ($request->query('sort') === 'oldest') {
            $query->oldest();
        } else {
            $query->latest('published_at');
        }

        return view('catalog.index', [
            'products' => $query->paginate(18)->withQueryString(),
            'categories' => Category::query()->with(['translations', 'parent'])->where('status', 'active')->orderBy('sort_order')->orderBy('name')->get(),
            'filters' => $request->only(['q', 'category', 'currency', 'min_price', 'max_price', 'sort']),
            'locale' => $locale,
        ]);
    }

    private function categoryTreeIds(int $categoryId): array
    {
        $ids = [$categoryId];
        $frontier = [$categoryId];

        while ($frontier !== []) {
            $children = Category::query()
                ->whereIn('parent_id', $frontier)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $frontier = array_values(array_diff($children, $ids));
            $ids = array_merge($ids, $frontier);
        }

        return $ids;
    }

    public function show(Product $product): View
    {
        abort_unless($product->status === 'active' && $product->visibility === 'public' && $product->published_at && $product->published_at->lte(now()), 404);
        $product->load(['store.vendorProfile', 'category.translations', 'images', 'prices', 'translations']);

        return view('catalog.show', ['product' => $product]);
    }
}
