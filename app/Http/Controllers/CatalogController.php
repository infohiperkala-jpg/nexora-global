<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\PlatformCurrency;
use App\Models\PlatformLocale;
use App\Support\CmsPublicData;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'integer', Rule::exists('categories', 'id')->where(fn ($query) => $query->where('status', 'active'))],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', Rule::exists('platform_currencies', 'code')->where(fn ($query) => $query->where('is_active', true))],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', 'in:price_low,price_high,oldest,newest'],
            'attributes' => ['nullable', 'array'],
        ]);

        if (($request->filled('min_price') || $request->filled('max_price') || in_array($request->query('sort'), ['price_low', 'price_high'], true)) && ! $request->filled('currency')) {
            throw ValidationException::withMessages([
                'currency' => __('Select a currency before filtering or sorting by price. Different currencies are not directly comparable.'),
            ]);
        }

        if ($request->filled('min_price') && $request->filled('max_price') && (float) $request->query('min_price') > (float) $request->query('max_price')) {
            throw ValidationException::withMessages([
                'max_price' => __('Maximum price must be greater than or equal to minimum price.'),
            ]);
        }

        $selectedCategory = $request->filled('category')
            ? Category::query()->with('attributeDefinitions')->where('status', 'active')->findOrFail((int) $request->query('category'))
            : null;

        $filterDefinitions = $selectedCategory
            ? $selectedCategory->attributeDefinitions->where('is_filterable', true)->where('is_visible', true)->values()
            : collect();

        $query = Product::query()
            ->published()
            ->with([
                'store.vendorProfile',
                'category.translations',
                'images',
                'prices' => fn ($prices) => $prices
                    ->whereIn('currency_code', PlatformCurrency::query()->where('is_active', true)->select('code'))
                    ->orderByDesc('is_default'),
                'translations',
            ])
            ->when($request->filled('q'), function ($builder) use ($request): void {
                $term = trim((string) $request->query('q'));
                $builder->where(function ($nested) use ($term): void {
                    $nested->where('name', 'like', '%'.$term.'%')
                        ->orWhere('sku', 'like', '%'.$term.'%')
                        ->orWhere('short_description', 'like', '%'.$term.'%')
                        ->orWhereHas('translations', function ($translations) use ($term): void {
                            $translations->where('locale', app()->getLocale())
                                ->where(function ($localized) use ($term): void {
                                    $localized->where('name', 'like', '%'.$term.'%')
                                        ->orWhere('short_description', 'like', '%'.$term.'%');
                                });
                        });
                });
            })
            ->when($selectedCategory, function ($builder) use ($selectedCategory): void {
                $builder->whereIn('category_id', $this->categoryTreeIds($selectedCategory->id));
            })
            ->when($request->filled('currency'), function ($builder) use ($request): void {
                $builder->whereHas('prices', fn ($prices) => $prices->where('currency_code', strtoupper((string) $request->query('currency'))));
            })
            ->when($request->filled('min_price') || $request->filled('max_price'), function ($builder) use ($request): void {
                $builder->whereHas('prices', function ($prices) use ($request): void {
                    $prices->where('currency_code', strtoupper((string) $request->query('currency')));
                    if ($request->filled('min_price')) {
                        $prices->where('amount', '>=', (float) $request->query('min_price'));
                    }
                    if ($request->filled('max_price')) {
                        $prices->where('amount', '<=', (float) $request->query('max_price'));
                    }
                });
            });

        foreach ($filterDefinitions as $definition) {
            $value = $request->input('attributes.'.$definition->code);
            if ($value === null || $value === '') {
                continue;
            }

            $jsonPath = 'attributes->'.$definition->code;
            $options = $definition->options ?? [];

            if ($definition->field_type === 'text') {
                if (! is_string($value) || mb_strlen($value) > 120) {
                    throw ValidationException::withMessages(['attributes.'.$definition->code => __('Enter up to 120 characters.')]);
                }
                $query->where($jsonPath, 'like', '%'.$value.'%');
            } elseif ($definition->field_type === 'number') {
                if (! is_numeric($value)) {
                    throw ValidationException::withMessages(['attributes.'.$definition->code => __('Enter a valid number.')]);
                }
                $query->where($jsonPath, (float) $value);
            } elseif ($definition->field_type === 'select') {
                if (! is_string($value) || ! in_array($value, $options, true)) {
                    throw ValidationException::withMessages(['attributes.'.$definition->code => __('Choose a valid option.')]);
                }
                $query->where($jsonPath, $value);
            } elseif ($definition->field_type === 'multiselect') {
                if (! is_array($value) || count($value) > count($options)) {
                    throw ValidationException::withMessages(['attributes.'.$definition->code => __('Choose one or more valid options.')]);
                }
                foreach ($value as $selectedOption) {
                    if (! is_string($selectedOption) || ! in_array($selectedOption, $options, true)) {
                        throw ValidationException::withMessages(['attributes.'.$definition->code => __('Choose only valid options.')]);
                    }
                }
                if ($value !== []) {
                    $query->where(function ($attributeQuery) use ($jsonPath, $value): void {
                        foreach ($value as $selectedOption) {
                            $attributeQuery->orWhereJsonContains($jsonPath, $selectedOption);
                        }
                    });
                }
            } elseif ($definition->field_type === 'boolean') {
                if (! in_array((string) $value, ['0', '1'], true)) {
                    throw ValidationException::withMessages(['attributes.'.$definition->code => __('Choose yes or no.')]);
                }
                $query->where($jsonPath, $value === '1' ? 'true' : 'false');
            }
        }

        if (in_array($request->query('sort'), ['price_low', 'price_high'], true)) {
            $direction = $request->query('sort') === 'price_high' ? 'desc' : 'asc';
            $priceSubquery = ProductPrice::query()
                ->select('amount')
                ->whereColumn('product_id', 'products.id')
                ->where('currency_code', strtoupper((string) $request->query('currency')))
                ->orderBy('amount', $direction)
                ->limit(1);
            $query->orderBy($priceSubquery, $direction)->orderByDesc('published_at');
        } elseif ($request->query('sort') === 'oldest') {
            $query->oldest();
        } else {
            $query->latest('published_at');
        }

        $products = $query->paginate(18)->withQueryString();

        return view('catalog.index', [
            'products' => $products,
            'categories' => Category::query()->with(['translations', 'parent'])
                ->where('status', 'active')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
            'currencies' => PlatformCurrency::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('code')->get(),
            'locales' => PlatformLocale::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('sort_order')->get(),
            'filterDefinitions' => $filterDefinitions,
            'selectedCategory' => $selectedCategory,
            'filters' => $request->only(['q', 'category', 'currency', 'min_price', 'max_price', 'sort', 'attributes']),
            'locale' => app()->getLocale(),
            'resultCount' => $products->total(),
        ] + CmsPublicData::forLocale(app()->getLocale()));
    }

    private function categoryTreeIds(int $categoryId): array
    {
        $ids = [$categoryId];
        $frontier = [$categoryId];

        while ($frontier !== []) {
            $children = Category::query()
                ->where('status', 'active')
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

        $currencies = PlatformCurrency::query()->where('is_active', true)->pluck('code');

        $product->load([
            'store.vendorProfile',
            'category.translations',
            'images',
            'prices' => fn ($prices) => $prices->whereIn('currency_code', $currencies)->orderByDesc('is_default'),
            'translations',
            'variants' => fn ($variants) => $variants->orderBy('sku'),
        ]);

        return view('catalog.show', [
            'product' => $product,
            'locales' => PlatformLocale::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('sort_order')->get(),
        ] + CmsPublicData::forLocale(app()->getLocale()));
    }
}
