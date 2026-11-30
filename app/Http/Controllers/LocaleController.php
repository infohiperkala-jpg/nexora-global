<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PlatformLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function switch(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'string', 'max:12'],
        ]);

        $locale = PlatformLocale::query()
            ->where('code', $data['locale'])
            ->where('is_active', true)
            ->firstOrFail();

        $request->session()->put('platform_locale', $locale->code);

        return redirect()->back();
    }
}
