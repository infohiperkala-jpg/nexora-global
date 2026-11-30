<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\CmsBanner;
use App\Models\CmsMenuItem;
use App\Models\CmsPage;
use App\Models\PlatformCurrency;
use App\Models\PlatformLocale;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    public function index(Request $request): View
    {
        $locale = app()->getLocale();
        $fallback = (string) config('app.fallback_locale', 'en');
        $locales = PlatformLocale::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->get();

        $menus = CmsMenuItem::query()
            ->where('is_active', true)
            ->whereIn('menu_location', ['header', 'footer'])
            ->where(function ($query) use ($locale): void {
                $query->whereNull('locale')->orWhere('locale', $locale);
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('menu_location');

        $banners = CmsBanner::query()
            ->where('placement', 'home.hero')
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->with(['translations' => fn ($query) => $query->whereIn('locale', array_unique([$locale, $fallback]))])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $categories = Category::query()
            ->where('status', 'active')
            ->whereNull('parent_id')
            ->with(['translations', 'children' => fn ($query) => $query->where('status', 'active')->with('translations')])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->limit(12)
            ->get();

        $currencies = PlatformCurrency::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('code')
            ->get();

        $products = Product::query()
            ->published()
            ->with([
                'store',
                'category.translations',
                'images',
                'translations',
                'prices' => fn ($query) => $query
                    ->whereIn('currency_code', $currencies->pluck('code'))
                    ->orderByDesc('is_default'),
            ])
            ->latest('published_at')
            ->limit(12)
            ->get();

        $footerPages = CmsPage::query()
            ->where('status', 'published')
            ->where('show_in_footer', true)
            ->with(['translations' => fn ($query) => $query->whereIn('locale', array_unique([$locale, $fallback]))])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn ($page) => $page->translations->firstWhere('locale', $locale)
                || $page->translations->firstWhere('locale', $fallback));

        return view('storefront.home', [
            'locales' => $locales,
            'headerMenus' => $menus->get('header', collect())->whereNull('parent_id')->values(),
            'footerMenus' => $menus->get('footer', collect())->whereNull('parent_id')->values(),
            'allMenus' => $menus,
            'banners' => $banners,
            'categories' => $categories,
            'currencies' => $currencies,
            'products' => $products,
            'footerPages' => $footerPages,
        ]);
    }
}
