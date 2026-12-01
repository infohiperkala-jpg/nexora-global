<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\PlatformCurrency;
use App\Models\VendorWithdrawalRequest;
use App\Models\Document;
use App\Services\VendorFinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(Request $request, VendorFinanceService $finance): View
    {
        $vendor = $request->user()->vendorProfile;
        abort_unless($vendor && $vendor->verification_status === 'approved', 403, 'An approved vendor profile is required.');

        $currencies = PlatformCurrency::query()->where('is_active', true)->orderBy('code')->get();
        $balances = [];
        foreach ($currencies as $currency) {
            $balances[$currency->code] = [
                'ledger' => $finance->balance($vendor, $currency->code),
                'available' => $finance->availableBalance($vendor, $currency->code),
            ];
        }

        $requests = VendorWithdrawalRequest::query()->where('vendor_profile_id', $vendor->id)->latest()->paginate(15);
        $withdrawalDocuments = Document::query()->where('documentable_type', 'vendor_withdrawal')->whereIn('documentable_id', $requests->getCollection()->pluck('id'))->where('visibility', 'customer_shared')->latest()->get()->groupBy('documentable_id');

        return view('vendor.finance.index', [
            'vendor' => $vendor,
            'currencies' => $currencies,
            'balances' => $balances,
            'requests' => $requests,
            'withdrawalDocuments' => $withdrawalDocuments,
        ]);
    }

    public function requestWithdrawal(Request $request, VendorFinanceService $finance): RedirectResponse
    {
        $vendor = $request->user()->vendorProfile;
        abort_unless($vendor && $vendor->verification_status === 'approved', 403);
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,9}(?:\.\d{1,9})?$/'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:platform_currencies,code'],
            'vendor_note' => ['nullable', 'string', 'max:500'],
        ]);
        $currency = PlatformCurrency::query()->where('code', strtoupper($data['currency_code']))->where('is_active', true)->firstOrFail();

        $finance->requestWithdrawal($vendor, $data['amount'], $currency->code, $data['vendor_note'] ?? null);

        return back()->with('status', 'Withdrawal request submitted for administrator review.');
    }
}
