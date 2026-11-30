<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\PlatformLocale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ApplyPlatformLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $available = Cache::remember('nexora.active_locales', 300, fn () => PlatformLocale::query()
            ->where('is_active', true)
            ->pluck('code')
            ->all());

        $default = Cache::remember('nexora.default_locale', 300, fn () => PlatformLocale::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->value('code'));

        $fallback = $default ?: (string) config('app.locale', 'en');
        $selected = $request->session()->get('platform_locale', $fallback);

        if (! in_array($selected, $available, true)) {
            $selected = $fallback;
        }

        App::setLocale($selected);

        return $next($request);
    }
}
