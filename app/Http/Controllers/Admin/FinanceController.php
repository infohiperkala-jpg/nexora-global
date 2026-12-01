<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LedgerTransaction;
use App\Models\VendorCommissionRule;
use App\Models\VendorProfile;
use App\Models\VendorWithdrawalRequest;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use App\Services\VendorFinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(): View
    {
        $withdrawals = VendorWithdrawalRequest::query()->with('vendorProfile.user', 'reviewer')->latest()->paginate(15, ['*'], 'withdrawals_page');
        $withdrawalDocuments = Document::query()->where('documentable_type', 'vendor_withdrawal')->whereIn('documentable_id', $withdrawals->getCollection()->pluck('id'))->latest()->get()->groupBy('documentable_id');

        return view('admin.finance.index', [
            'platformRule' => VendorCommissionRule::query()->where('scope_key', 'platform')->first(),
            'vendorRules' => VendorCommissionRule::query()->with('vendorProfile')->whereNotNull('vendor_profile_id')->latest()->paginate(15, ['*'], 'rules_page'),
            'vendors' => VendorProfile::query()->where('verification_status', 'approved')->orderBy('business_name')->get(),
            'withdrawals' => $withdrawals,
            'withdrawalDocuments' => $withdrawalDocuments,
            'transactions' => LedgerTransaction::query()->with('entries.account', 'entries.vendorProfile')->latest('posted_at')->limit(30)->get(),
        ]);
    }

    public function saveCommission(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vendor_profile_id' => ['nullable', 'integer', 'exists:vendor_profiles,id'],
            'commission_percent' => ['required', 'numeric', 'min:0', 'max:100', 'regex:/^\d{1,3}(?:\.\d{1,2})?$/'],
            'effective_from' => ['nullable', 'date'],
        ]);
        $bps = (int) round(((float) $data['commission_percent']) * 100);
        $scope = empty($data['vendor_profile_id']) ? 'platform' : 'vendor:'.(int) $data['vendor_profile_id'];

        DB::transaction(function () use ($request, $data, $bps, $scope): void {
            VendorCommissionRule::query()->updateOrCreate(
                ['scope_key' => $scope],
                [
                    'vendor_profile_id' => $data['vendor_profile_id'] ?? null,
                    'commission_bps' => $bps,
                    'effective_from' => $data['effective_from'] ?? now(),
                    'is_active' => true,
                    'updated_by' => $request->user()->id,
                ],
            );
        });

        return back()->with('status', 'Commission rule saved. It applies to future settlement calculations; existing ledger postings are unchanged.');
    }

    public function reviewWithdrawal(Request $request, VendorWithdrawalRequest $withdrawal, VendorFinanceService $finance): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);
        $finance->review($withdrawal, (int) $request->user()->id, $data['decision'], $data['admin_note'] ?? null);

        return back()->with('status', 'Withdrawal request reviewed.');
    }

    public function markWithdrawalPaid(Request $request, VendorWithdrawalRequest $withdrawal, VendorFinanceService $finance): RedirectResponse
    {
        $data = $request->validate([
            'payout_reference' => ['required', 'string', 'min:4', 'max:190'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);
        $path = null;
        if ($request->hasFile('file')) {
            $path = $request->file('file')->store('documents/vendor-withdrawals/'.date('Y/m'), 'local');
            abort_unless($path, 500, 'Payout evidence storage failed.');
        }
        try {
            DB::transaction(function () use ($finance, $withdrawal, $request, $data, $path): void {
                $finance->markPaid($withdrawal, (int) $request->user()->id, $data['payout_reference']);
                if ($path !== null) {
                    $file = $request->file('file');
                    Document::query()->create([
                        'documentable_type' => 'vendor_withdrawal', 'documentable_id' => $withdrawal->id,
                        'uploaded_by' => $request->user()->id, 'title' => 'Vendor payout bank proof',
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'storage_disk' => 'local', 'storage_path' => $path,
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'extension' => strtolower($file->getClientOriginalExtension()),
                        'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                        'category' => 'vendor_payout', 'visibility' => 'customer_shared',
                    ]);
                }
            });
        } catch (\\Throwable $exception) {
            if ($path !== null) Storage::disk('local')->delete($path);
            throw $exception;
        }

        return back()->with('status', 'Payout recorded with its bank evidence.');
    }
}
