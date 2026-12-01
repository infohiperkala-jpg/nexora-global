<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvoiceProfile;
use App\Models\Order;
use App\Models\SalesInvoice;
use App\Models\Store;
use App\Services\Invoices\SalesInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SalesInvoiceController extends Controller
{
    public function index(): View
    {
        return view('admin.invoices.index', [
            'profiles' => InvoiceProfile::query()->with('store')->orderBy('store_id')->get(),
            'stores' => Store::query()->with('vendorProfile')->orderBy('name')->get(),
            'orders' => Order::query()->with(['user', 'items.store'])->latest('id')->limit(100)->get(),
            'invoices' => SalesInvoice::query()->with(['store', 'customer', 'lines'])->latest('id')->limit(100)->get(),
        ]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'registered_address' => ['nullable', 'string', 'max:5000'],
            'invoice_prefix' => ['required', 'string', 'max:24', 'regex:/^[A-Za-z0-9_-]+$/'],
            'tax_regime_reference' => ['nullable', 'string', 'max:120'],
            'official_enabled' => ['nullable', 'boolean'],
        ]);
        $profile = InvoiceProfile::query()->firstOrNew(['store_id' => $data['store_id']]);
        $profile->fill($data);
        $profile->official_enabled = (bool) ($data['official_enabled'] ?? false);
        $profile->updated_by = $request->user()->id;
        $profile->save();

        return back()->with('status', 'پروفایل اسناد فروش ذخیره شد.');
    }

    public function store(Request $request, SalesInvoiceService $service): RedirectResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'document_type' => ['required', Rule::in(['proforma', 'official', 'informal'])],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $invoice = $service->createFromOrder(
            Order::query()->findOrFail($data['order_id']),
            (int) $data['store_id'],
            $data['document_type'],
            (int) $request->user()->id,
            $data['valid_until'] ?? null
        );

        return back()->with('status', 'پیش‌نویس سند '.$invoice->id.' آماده شد.');
    }

    public function issue(SalesInvoice $invoice, Request $request, SalesInvoiceService $service): RedirectResponse
    {
        $service->issue($invoice, (int) $request->user()->id);

        return back()->with('status', 'سند صادر شد.');
    }

    public function void(SalesInvoice $invoice, Request $request, SalesInvoiceService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);
        $service->void($invoice, (int) $request->user()->id, $data['reason']);

        return back()->with('status', 'سند با حفظ سابقه ابطال شد.');
    }
}
