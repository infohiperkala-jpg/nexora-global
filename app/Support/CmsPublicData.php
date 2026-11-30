<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\CmsBanner;
use App\Models\CmsMenuItem;
use App\Models\CmsPage;

class CmsPublicData
{
    public static function forLocale(string $locale): array
    {
        $fallback = (string) config('app.fallback_locale', 'en');
        $locales = array_values(array_unique([$locale, $fallback]));

        $menuGroups = CmsMenuItem::query()
            ->whereIn('menu_location', ['header', 'footer'])
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('locale')->orWhereIn('locale', $locales))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (CmsMenuItem $item) => $item->menu_location.'|'.($item->parent_id ?? 0).'|'.$item->url);

        $menus = $menuGroups->map(
            fn ($items) => $items->firstWhere('locale', $locale)
                ?? $items->firstWhere('locale', $fallback)
                ?? $items->firstWhere('locale', null)
        )->filter()->values();

        $allMenus = $menus->groupBy('menu_location');
        $headerMenu = $allMenus->get('header', collect())->values();
        $headerMenus = $headerMenu->whereNull('parent_id')->values();
        $footerMenus = $allMenus->get('footer', collect())->whereNull('parent_id')->values();

        $footerPages = CmsPage::query()
            ->where('status', 'published')
            ->where('show_in_footer', true)
            ->with(['translations' => fn ($query) => $query->whereIn('locale', $locales)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $heroBanner = CmsBanner::query()
            ->where('placement', 'home.hero')
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->with(['translations' => fn ($query) => $query->whereIn('locale', $locales)])
            ->orderBy('sort_order')
            ->first();

        $heroBannerTranslation = $heroBanner?->translations->firstWhere('locale', $locale)
            ?? $heroBanner?->translations->firstWhere('locale', $fallback);

        return [
            'headerMenu' => $headerMenu,
            'headerMenus' => $headerMenus,
            'footerMenus' => $footerMenus,
            'allMenus' => $allMenus,
            'footerPages' => $footerPages,
            'heroBanner' => $heroBanner,
            'heroBannerTranslation' => $heroBannerTranslation,
            'fallbackLocale' => $fallback,
        ];
    }
}
