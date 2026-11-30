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
            ->where('menu_location', 'header')
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('locale')->orWhereIn('locale', $locales))
            ->orderBy('sort_order')
            ->get()
            ->groupBy(fn (CmsMenuItem $item) => ($item->parent_id ?? 0).'|'.$item->url);

        $headerMenu = $menuGroups->map(
            fn ($items) => $items->firstWhere('locale', $locale)
                ?? $items->firstWhere('locale', $fallback)
                ?? $items->firstWhere('locale', null)
        )->filter()->values();

        $footerMenuGroups = CmsMenuItem::query()
            ->where('menu_location', 'footer')
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('locale')->orWhereIn('locale', $locales))
            ->orderBy('sort_order')
            ->get()
            ->groupBy(fn (CmsMenuItem $item) => ($item->parent_id ?? 0).'|'.$item->url);

        $footerMenu = $footerMenuGroups->map(
            fn ($items) => $items->firstWhere('locale', $locale)
                ?? $items->firstWhere('locale', $fallback)
                ?? $items->firstWhere('locale', null)
        )->filter()->values();

        $footerPages = CmsPage::query()
            ->where('status', 'published')
            ->where('show_in_footer', true)
            ->with(['translations' => fn ($query) => $query->whereIn('locale', $locales)])
            ->orderBy('sort_order')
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
            'footerPages' => $footerPages,
            'footerMenu' => $footerMenu,
            'heroBanner' => $heroBanner,
            'heroBannerTranslation' => $heroBannerTranslation,
            'fallbackLocale' => $fallback,
        ];
    }
}
