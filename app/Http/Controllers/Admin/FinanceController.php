<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LedgerTransaction;
use App\Models\VendorCommissionRule;
use App\Models\VendorProfile;
use App\Models\VendorWithdrawalRequest;
use App\Services\VendorFinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FinanceController extends Controller
{
    public function index(): View
    {
        return view('admin.finance.index', [
            'platformRule' => VendorCommissionRule::query()->where('scope_key', 'platform')->first(),
            'vendorRules' => VendorCommissionRule::query()->with('vendorProfile')->whereNotNull('vendor_profile_id')->latest()->paginate(15, ['*'], 'rules_page'),
            'vendors' => VendorProfile::query()->where('verification_status', 'approved')->orderBy('business_name')->get(),
            'withdrawals' => VendorWithdrawalRequest::query()->with('vendorProfile.user', 'reviewer')->latest()->paginate(15, ['*'], 'withdrawals_page'),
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
        ]);
        $finance->markPaid($withdrawal, (int) $request->user()->id, $data['payout_reference']);

        return back()->with('status', 'Payout recorded with the supplied external reference.');
    }
}
