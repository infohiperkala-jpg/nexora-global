<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\InventoryAccountMapping;
use App\Models\SupplierInvoiceAccountMapping;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\PlatformCurrency;
use App\Services\Accounting\JournalPostingService;
use App\Services\Accounting\FiscalPeriodClosingService;
use App\Services\Accounting\GeneralLedgerReportService;
use App\Services\Accounting\FinancialStatementReportService;
use App\Services\Accounting\CashFlowReportService;
use App\Services\Accounting\FiscalYearEndService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountingController extends Controller
{
    public function index(): View
    {
        return view('admin.accounting.index', [
            'accounts' => AccountingAccount::query()->with('parent')->orderBy('code')->get(),
            'inventoryMappings' => InventoryAccountMapping::query()->with(['store.vendorProfile', 'inventoryAccount', 'grniAccount', 'adjustmentGainAccount', 'adjustmentLossAccount', 'cogsAccount'])->get(),
            'supplierInvoiceMappings' => SupplierInvoiceAccountMapping::query()->with(['store', 'accountsPayableAccount', 'purchasePriceVarianceAccount'])->get(),
            'stores' => Store::query()->with('vendorProfile')->orderBy('name')->get(),
            'fiscalYears' => AccountingFiscalYear::query()->withCount(['periods', 'journals'])->latest('starts_on')->get(),
            'periods' => AccountingPeriod::query()->where('status', 'open')->with('fiscalYear')->orderByDesc('starts_on')->get(),
            'journals' => AccountingJournal::query()->with('period', 'lines.account')->latest('accounting_date')->limit(30)->get(),
            'journalDocuments' => DB::table('documents')->where('documentable_type', 'accounting_journal')->whereIn('documentable_id', AccountingJournal::query()->pluck('id'))->latest()->get()->groupBy('documentable_id'),
            'trialBalance' => DB::table('accounting_accounts')
                ->leftJoin('accounting_journal_lines', 'accounting_journal_lines.account_id', '=', 'accounting_accounts.id')
                ->leftJoin('accounting_journals', function ($join): void {
                    $join->on('accounting_journals.id', '=', 'accounting_journal_lines.journal_id')
                        ->where('accounting_journals.status', '=', 'posted');
                })
                ->where('accounting_accounts.is_active', true)
                ->groupBy('accounting_accounts.id', 'accounting_accounts.code', 'accounting_accounts.name', 'accounting_accounts.account_class')
                ->orderBy('accounting_accounts.code')
                ->select('accounting_accounts.id', 'accounting_accounts.code', 'accounting_accounts.name', 'accounting_accounts.account_class')
                ->selectRaw('COALESCE(SUM(accounting_journal_lines.base_debit), 0) AS debit_total')
                ->selectRaw('COALESCE(SUM(accounting_journal_lines.base_credit), 0) AS credit_total')
                ->get(),
            'trialBalanceTotals' => DB::table('accounting_journal_lines')
                ->join('accounting_journals', 'accounting_journals.id', '=', 'accounting_journal_lines.journal_id')
                ->where('accounting_journals.status', 'posted')
                ->selectRaw('COALESCE(SUM(accounting_journal_lines.base_debit), 0) AS debit_total')
                ->selectRaw('COALESCE(SUM(accounting_journal_lines.base_credit), 0) AS credit_total')
                ->first(),
        ]);
    }

    public function generalLedger(Request $request, GeneralLedgerReportService $reports): View
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $report = $reports->forAccount((int) $data['account_id'], $data['from'] ?? null, $data['to'] ?? null);
        $journalIds = collect($report['rows'])->pluck('journal_id')->unique();
        $report['journalDocuments'] = DB::table('documents')->where('documentable_type', 'accounting_journal')->whereIn('documentable_id', $journalIds)->latest()->get()->groupBy('documentable_id');
        $report['accounts'] = AccountingAccount::query()->where('allows_posting', true)->orderBy('code')->get();
        return view('admin.accounting.general-ledger', $report);
    }

    public function subsidiaryLedger(Request $request, GeneralLedgerReportService $reports): View
    {
        $data = $request->validate([
            'party_type' => ['required', Rule::in(['customer', 'vendor'])],
            'party_id' => ['required', 'integer', 'min:1'],
            'account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $party = $data['party_type'] === 'customer'
            ? User::query()->findOrFail($data['party_id'])
            : VendorProfile::query()->findOrFail($data['party_id']);
        $report = $reports->forAccount((int) $data['account_id'], $data['from'] ?? null, $data['to'] ?? null, $data['party_type'], (int) $data['party_id']);
        $journalIds = collect($report['rows'])->pluck('journal_id')->unique();
        $report['journalDocuments'] = DB::table('documents')->where('documentable_type', 'accounting_journal')->whereIn('documentable_id', $journalIds)->latest()->get()->groupBy('documentable_id');
        $report['party_label'] = $data['party_type'] === 'customer' ? $party->name.' · '.$party->email : $party->business_name;
        $report['party_type'] = $data['party_type'];
        $report['party_id'] = (int) $data['party_id'];
        $report['accounts'] = AccountingAccount::query()->where('allows_posting', true)->orderBy('code')->get();
        return view('admin.accounting.general-ledger', $report);
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:accounting_accounts,id'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:accounting_accounts,code'],
            'name' => ['required', 'string', 'max:160'],
            'account_class' => ['required', Rule::in(['asset', 'liability', 'equity', 'revenue', 'expense', 'cost'])],
            'normal_balance' => ['required', Rule::in(['debit', 'credit'])],
            'allows_posting' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($data): void {
            $parent = null;
            if (! empty($data['parent_id'])) {
                $parent = AccountingAccount::query()->lockForUpdate()->findOrFail($data['parent_id']);
                if ($parent->account_class !== $data['account_class']) {
                    abort(422, 'حساب‌های فرزند باید از همان گروه حساب والد استفاده کنند.');
                }
                if ($parent->level >= 20) {
                    abort(422, 'ساختار درختی سرفصل حساب‌ها حداکثر می‌تواند ۲۰ سطح داشته باشد.');
                }
                if ($parent->allows_posting) {
                    $parent->update(['allows_posting' => false]);
                }
            }

            AccountingAccount::query()->create([
                'parent_id' => $parent?->id,
                'code' => $data['code'],
                'name' => $data['name'],
                'account_class' => $data['account_class'],
                'normal_balance' => $data['normal_balance'],
                'level' => $parent ? $parent->level + 1 : 1,
                'allows_posting' => $parent ? (bool) ($data['allows_posting'] ?? true) : (bool) ($data['allows_posting'] ?? true),
                'is_system' => false,
                'is_active' => true,
            ]);
        }, 3);

        return back()->with('status', 'حساب ایجاد شد.');
    }

    public function storeFiscalYear(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:accounting_fiscal_years,code'],
            'name' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ]);

        DB::transaction(function () use ($data): void {
            $baseCurrency = PlatformCurrency::query()->where('is_default', true)->where('is_active', true)->firstOrFail();
            $start = CarbonImmutable::parse($data['starts_on'])->startOfDay();
            $end = CarbonImmutable::parse($data['ends_on'])->startOfDay();
            $overlap = AccountingFiscalYear::query()
                ->whereDate('starts_on', '<=', $end->toDateString())
                ->whereDate('ends_on', '>=', $start->toDateString())
                ->exists();
            if ($overlap) {
                abort(422, 'بازه تاریخ سال مالی نمی‌تواند با سال مالی دیگری هم‌پوشانی داشته باشد.');
            }

            $year = AccountingFiscalYear::query()->create([
                'code' => $data['code'],
                'name' => $data['name'],
                'base_currency_code' => $baseCurrency->code,
                'starts_on' => $start,
                'ends_on' => $end,
                'status' => 'open',
            ]);

            $cursor = $start->startOfMonth();
            while ($cursor->lessThanOrEqualTo($end)) {
                $periodStart = $cursor->lessThan($start) ? $start : $cursor;
                $monthEnd = $cursor->endOfMonth();
                $periodEnd = $monthEnd->greaterThan($end) ? $end : $monthEnd;
                $year->periods()->create([
                    'code' => $cursor->format('Y-m'),
                    'name' => $cursor->format('F Y'),
                    'starts_on' => $periodStart,
                    'ends_on' => $periodEnd,
                    'status' => 'open',
                ]);
                $cursor = $cursor->addMonth()->startOfMonth();
            }
        }, 3);

        return back()->with('status', 'سال مالی و دوره‌های ماهانه آن ایجاد شدند.');
    }


    public function storeJournal(Request $request, JournalPostingService $posting): RedirectResponse
    {
        $data = $request->validate([
            'period_id' => ['required', 'integer', 'exists:accounting_periods,id'],
            'journal_number' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:accounting_journals,journal_number'],
            'document_date' => ['required', 'date'],
            'accounting_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:50'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'lines.*.currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
            'lines.*.base_debit' => ['required', 'numeric', 'min:0'],
            'lines.*.base_credit' => ['required', 'numeric', 'min:0'],
            'lines.*.exchange_rate' => ['required', 'numeric', 'gt:0'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.party_type' => ['nullable', Rule::in(['customer', 'vendor'])],
            'lines.*.party_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $period = AccountingPeriod::query()->findOrFail($data['period_id']);
        $journal = $posting->createDraft([
            'period_id' => $period->id,
            'journal_number' => $data['journal_number'],
            'document_date' => $data['document_date'],
            'accounting_date' => $data['accounting_date'],
            'description' => $data['description'],
            'created_by' => (int) $request->user()->id,
        ], $data['lines']);

        return back()->with('status', 'پیش‌نویس سند حسابداری '.$journal->journal_number.' ایجاد شد. پس از بررسی، در صورت آماده بودن آن را قطعی کنید.');
    }

    public function postJournal(Request $request, AccountingJournal $journal, JournalPostingService $posting): RedirectResponse
    {
        $posting->post($journal, (int) $request->user()->id);

        return back()->with('status', 'سند حسابداری ثبت قطعی و قفل شد.');
    }
    public function closePeriod(Request $request, AccountingPeriod $period, FiscalPeriodClosingService $closing): RedirectResponse
    {
        $closing->closePeriod($period, (int) $request->user()->id);

        return back()->with('status', 'دوره حسابداری بسته و قفل شد.');
    }

    public function closeFiscalYear(Request $request, AccountingFiscalYear $year, FiscalYearEndService $yearEnd): RedirectResponse
    {
        $data = $request->validate([
            'retained_earnings_account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
        ]);
        $journal = $yearEnd->close($year, (int) $data['retained_earnings_account_id'], (int) $request->user()->id);

        return back()->with('status', $journal
            ? 'Year-end closing journal '.$journal->journal_number.' posted; final period and fiscal year are closed.'
            : 'No profit-and-loss balances existed. Final period and fiscal year are closed without a closing journal.');
    }

    public function createOpeningBalances(Request $request, AccountingFiscalYear $year, FiscalYearEndService $yearEnd): RedirectResponse
    {
        $data = $request->validate([
            'previous_fiscal_year_id' => ['required', 'integer', 'exists:accounting_fiscal_years,id'],
        ]);
        $journal = $yearEnd->createOpeningBalances(
            $year,
            AccountingFiscalYear::query()->findOrFail((int) $data['previous_fiscal_year_id']),
            (int) $request->user()->id
        );

        return back()->with('status', 'مانده‌های افتتاحیه در سند حسابداری '.$journal->journal_number.'.');
    }


    public function cashFlow(Request $request, CashFlowReportService $reports): View
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        return view('admin.accounting.cash-flow', $reports->build($data['from'], $data['to']));
    }

    public function storeCashFlowMapping(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'cash_flow_role' => ['required', Rule::in(['cash', 'operating', 'investing', 'financing', 'excluded'])],
        ]);
        $account = AccountingAccount::query()->where('allows_posting', true)->findOrFail((int) $data['account_id']);
        if ($data['cash_flow_role'] === 'cash' && $account->account_class !== 'asset') {
            abort(422, 'فقط حساب‌های دارایی را می‌توان به‌عنوان وجه نقد یا معادل وجه نقد نگاشت کرد.');
        }

        DB::table('accounting_cash_flow_mappings')->updateOrInsert(
            ['account_id' => $account->id],
            ['cash_flow_role' => $data['cash_flow_role'], 'updated_by' => (int) $request->user()->id, 'updated_at' => now(), 'created_at' => now()]
        );

        return back()->with('status', 'نگاشت حساب جریان نقدی ذخیره شد.');
    }


    public function storeSupplierInvoiceAccountMapping(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'accounts_payable_account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'purchase_price_variance_account_id' => ['nullable', 'integer', 'exists:accounting_accounts,id'],
        ]);
        $payable = AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->findOrFail((int) $data['accounts_payable_account_id']);
        $variance = isset($data['purchase_price_variance_account_id'])
            ? AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->findOrFail((int) $data['purchase_price_variance_account_id'])
            : null;
        if ($payable->account_class !== 'liability'
            || ($variance && ($variance->account_class !== 'expense' || $variance->id === $payable->id))) {
            throw ValidationException::withMessages(['accounts_payable_account_id' => 'حساب‌های پرداختنی باید از نوع بدهی باشند و اختلاف قیمت باید به یک حساب هزینه مجزا نگاشت شود.']);
        }

        $existing = SupplierInvoiceAccountMapping::query()->where('store_id', (int) $data['store_id'])->first();
        SupplierInvoiceAccountMapping::query()->updateOrCreate(
            ['store_id' => (int) $data['store_id']],
            [
                'accounts_payable_account_id' => $payable->id,
                'purchase_price_variance_account_id' => $variance?->id,
                'created_by' => $existing?->created_by ?? (int) $request->user()->id,
                'updated_by' => (int) $request->user()->id,
            ]
        );

        return back()->with('status', 'حساب‌های فاکتور تأمین‌کننده برای فروشگاه نگاشت شدند.');
    }

    public function financialStatements(Request $request, FinancialStatementReportService $reports): View
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        return view('admin.accounting.financial-statements', $reports->build($data['from'], $data['to']));
    }

    public function storeInventoryAccountMapping(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'exists:stores,id'],
            'inventory_account_id' => ['required', 'integer', 'different:grni_account_id', 'exists:accounting_accounts,id'],
            'grni_account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'adjustment_gain_account_id' => ['required', 'integer', 'different:adjustment_loss_account_id', 'exists:accounting_accounts,id'],
            'adjustment_loss_account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
            'cogs_account_id' => ['required', 'integer', 'exists:accounting_accounts,id'],
        ]);

        $inventory = AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->findOrFail((int) $data['inventory_account_id']);
        $grni = AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->findOrFail((int) $data['grni_account_id']);
        $gain = AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->findOrFail((int) $data['adjustment_gain_account_id']);
        $loss = AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->findOrFail((int) $data['adjustment_loss_account_id']);
        $cogs = AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->findOrFail((int) $data['cogs_account_id']);
        if ($inventory->account_class !== 'asset' || $grni->account_class !== 'liability' || $gain->account_class !== 'revenue' || $loss->account_class !== 'expense' || ! in_array($cogs->account_class, ['expense', 'cost'], true) || $gain->id === $loss->id || in_array($gain->id, [$inventory->id, $grni->id], true) || in_array($loss->id, [$inventory->id, $grni->id], true) || in_array($cogs->id, [$inventory->id, $grni->id, $gain->id, $loss->id], true)) {
            throw ValidationException::withMessages([
                'inventory_account_id' => 'Inventory must be an active posting asset account.',
                'grni_account_id' => 'GRNI must be an active posting liability account.',
            ]);
        }

        $existing = InventoryAccountMapping::query()->where('store_id', (int) $data['store_id'])->first();
        InventoryAccountMapping::query()->updateOrCreate(
            ['store_id' => (int) $data['store_id']],
            [
                'inventory_account_id' => $inventory->id,
                'grni_account_id' => $grni->id,
                'adjustment_gain_account_id' => $gain->id,
                'adjustment_loss_account_id' => $loss->id,
                'cogs_account_id' => $cogs->id,
                'created_by' => $existing?->created_by ?? (int) $request->user()->id,
                'updated_by' => (int) $request->user()->id,
            ]
        );

        return back()->with('status', 'حساب‌های موجودی، GRNI، سود و زیان اصلاح و بهای تمام‌شده فروش برای فروشگاه نگاشت شدند.');
    }

}
