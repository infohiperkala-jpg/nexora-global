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
            'amount' => ['required', 'string', 'regex:/^\\d{1,9}(?:\\.\\d{1,9})?$/'],
            'currency_code' => ['required', 'string', 'size:3', 'exists:platform_currencies,code'],
            'vendor_note' => ['nullable', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);
        $currency = PlatformCurrency::query()->where('code', strtoupper($data['currency_code']))->where('is_active', true)->firstOrFail();
        $path = null;
        if ($request->hasFile('file')) {
            $path = $request->file('file')->store('documents/vendor-withdrawals/'.date('Y/m'), 'local');
            abort_unless($path, 500, 'Withdrawal evidence storage failed.');
        }
        try {
            DB::transaction(function () use ($finance, $vendor, $data, $currency, $request, $path): void {
                $withdrawal = $finance->requestWithdrawal($vendor, $data['amount'], $currency->code, $data['vendor_note'] ?? null);
                if ($path !== null) {
                    $file = $request->file('file');
                    Document::query()->create([
                        'documentable_type' => 'vendor_withdrawal', 'documentable_id' => $withdrawal->id,
                        'uploaded_by' => $request->user()->id, 'title' => 'Withdrawal request supporting document',
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'storage_disk' => 'local', 'storage_path' => $path,
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'extension' => strtolower($file->getClientOriginalExtension()),
                        'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                        'category' => 'vendor_withdrawal', 'visibility' => 'customer_shared',
                    ]);
                }
            });
        } catch (\\Throwable $exception) {
            if ($path !== null) Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Withdrawal request and supporting evidence submitted for review.');
    }
}}
