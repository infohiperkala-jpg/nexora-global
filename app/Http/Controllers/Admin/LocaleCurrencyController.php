<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformCurrency;
use App\Models\PlatformLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class LocaleCurrencyController extends Controller
{
    public function index(): View
    {
        return view('admin.locales-currencies.index', [
            'locales' => PlatformLocale::query()->orderByDesc('is_default')->orderBy('sort_order')->get(),
            'currencies' => PlatformCurrency::query()->orderByDesc('is_default')->orderBy('code')->get(),
        ]);
    }

    public function storeLocale(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12', 'regex:/^[a-z]{2,3}([_-][A-Za-z0-9]{2,8})?$/', 'unique:platform_locales,code'],
            'native_name' => ['required', 'string', 'max:100'],
            'english_name' => ['required', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        DB::transaction(function () use ($request, $data): void {
            $locale = PlatformLocale::create($data + ['is_active' => true, 'is_default' => false]);
            $this->audit($request, 'locale.created', $locale);
        });

        Cache::forget('nexora.active_locales');
        Cache::forget('nexora.default_locale');

        return back()->with('status', 'Language added. Translation content must still be supplied for each language.');
    }

    public function updateLocale(Request $request, PlatformLocale $locale): RedirectResponse
    {
        $data = $request->validate([
            'native_name' => ['required', 'string', 'max:100'],
            'english_name' => ['required', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        DB::transaction(function () use ($request, $locale, $data): void {
            $locale->update($data + ['is_active' => $request->boolean('is_active')]);
            if ($request->boolean('is_default')) {
                PlatformLocale::query()->where('id', '<>', $locale->id)->update(['is_default' => false]);
                $locale->update(['is_active' => true, 'is_default' => true]);
            } elseif ($locale->is_default) {
                $locale->update(['is_default' => false]);
            }
            $this->audit($request, 'locale.updated', $locale);
        });

        Cache::forget('nexora.active_locales');
        Cache::forget('nexora.default_locale');

        return back()->with('status', 'Language settings updated.');
    }

    public function storeCurrency(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/', 'unique:platform_currencies,code'],
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['nullable', 'string', 'max:12'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:6'],
            'manual_rate_to_base' => ['nullable', 'numeric', 'gt:0', 'max:999999999999'],
        ]);

        DB::transaction(function () use ($request, $data): void {
            $data['rate_source'] = 'manual';
            $data['rate_updated_at'] = filled($data['manual_rate_to_base'] ?? null) ? now() : null;
            $data['is_active'] = true;
            $data['is_default'] = false;
            $currency = PlatformCurrency::create($data);
            $this->audit($request, 'currency.created', $currency);
        });

        return back()->with('status', 'Currency added. Exchange rates are manual and are not represented as live market rates.');
    }

    public function updateCurrency(Request $request, PlatformCurrency $currency): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'symbol' => ['nullable', 'string', 'max:12'],
            'decimal_places' => ['required', 'integer', 'min:0', 'max:6'],
            'manual_rate_to_base' => ['nullable', 'numeric', 'gt:0', 'max:999999999999'],
        ]);

        DB::transaction(function () use ($request, $currency, $data): void {
            $data['rate_source'] = 'manual';
            $data['rate_updated_at'] = filled($data['manual_rate_to_base'] ?? null) ? now() : null;
            $data['is_active'] = $request->boolean('is_active');
            $currency->update($data);
            if ($request->boolean('is_default')) {
                PlatformCurrency::query()->where('id', '<>', $currency->id)->update(['is_default' => false]);
                $currency->update(['is_active' => true, 'is_default' => true]);
            } elseif ($currency->is_default) {
                $currency->update(['is_default' => false]);
            }
            $this->audit($request, 'currency.updated', $currency);
        });

        return back()->with('status', 'Currency settings updated.');
    }

    private function audit(Request $request, string $action, object $subject): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->id,
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => $subject->id,
            'metadata' => ['code' => $subject->code],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
