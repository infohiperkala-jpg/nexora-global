<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CmsPage;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CmsPageController extends Controller
{
    public function show(Request $request, string $slug): View
    {
        $locale = app()->getLocale();
        $page = CmsPage::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->with(['translations' => fn ($query) => $query->whereIn('locale', array_unique([$locale, config('app.fallback_locale', 'en')]))])
            ->firstOrFail();

        $translation = $page->translations->firstWhere('locale', $locale)
            ?? $page->translations->firstWhere('locale', config('app.fallback_locale', 'en'));

        abort_unless($translation, 404);

        return view('cms.page', ['page' => $page, 'translation' => $translation]);
    }
}
