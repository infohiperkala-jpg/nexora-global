<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountingAccount;
use App\Models\AccountingBankAccount;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\AccountingJournalLine;
use App\Services\Accounting\BankReconciliationService;
use App\Services\Accounting\BankStatementImportService;
use App\Services\Accounting\BankReconciliationAnalysisService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BankReconciliationController extends Controller
{
    public function index(BankReconciliationAnalysisService $analysisService): View
    {
        $reconciliations = BankReconciliation::query()->with('bankAccount.accountingAccount', 'lines.matchedJournalLine.journal', 'imports.importedBy')->latest('statement_date')->limit(50)->get();
        foreach ($reconciliations as $reconciliation) {
            $reconciliation->setAttribute('analysis', $analysisService->analyze($reconciliation));
        }

        return view('admin.accounting.bank-reconciliation', [
            'accounts' => AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->orderBy('code')->get(),
            'bankAccounts' => AccountingBankAccount::query()->with('accountingAccount')->where('is_active', true)->orderBy('bank_name')->get(),
            'reconciliations' => $reconciliations,
        ]);
    }

    public function storeBankAccount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'accounting_account_id' => ['required', 'integer', 'exists:accounting_accounts,id', 'unique:accounting_bank_accounts,accounting_account_id'],
            'bank_name' => ['required', 'string', 'max:120'],
            'account_name' => ['required', 'string', 'max:120'],
            'account_reference' => ['nullable', 'string', 'max:80'],
            'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
        ]);
        $account = AccountingAccount::query()->findOrFail($data['accounting_account_id']);
        if (! $account->allows_posting || ! $account->is_active || $account->account_class !== 'asset') {
            return back()->withErrors(['accounting_account_id' => 'یک حساب دارایی فعال و قابل ثبت انتخاب کنید.'])->withInput();
        }
        AccountingBankAccount::query()->create(array_merge($data, ['currency_code' => strtoupper($data['currency_code']), 'created_by' => $request->user()->id]));

        return back()->with('status', 'حساب بانکی به سرفصل حساب‌ها متصل شد.');
    }

    public function storeReconciliation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer', 'exists:accounting_bank_accounts,id'],
            'statement_date' => ['required', 'date'],
            'statement_ending_balance' => ['required', 'numeric'],
        ]);
        $bank = AccountingBankAccount::query()->where('is_active', true)->findOrFail($data['bank_account_id']);
        $reconciliation = BankReconciliation::query()->create([
            'bank_account_id' => $bank->id,
            'statement_date' => $data['statement_date'],
            'statement_ending_balance' => $data['statement_ending_balance'],
            'currency_code' => $bank->currency_code,
            'status' => 'draft',
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.accounting.bank-reconciliations.index')->with('status', 'پیش‌نویس مغایرت‌گیری شماره '.$reconciliation->id.' ایجاد شد. برای آغاز تطبیق، ردیف‌های صورت‌حساب را وارد کنید.');
    }

    public function storeStatementLine(Request $request, BankReconciliation $reconciliation): RedirectResponse
    {
        abort_unless($reconciliation->status === 'draft', 409, 'مغایرت‌گیری‌های تکمیل‌شده قفل هستند.');
        $data = $request->validate([
            'transaction_date' => ['required', 'date', 'before_or_equal:'.$reconciliation->statement_date->toDateString()],
            'bank_reference' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'max:255'],
            'signed_amount' => ['required', 'numeric', 'not_in:0'],
        ]);
        BankStatementLine::query()->create($data + ['bank_reconciliation_id' => $reconciliation->id]);

        return back()->with('status', 'ردیف صورت‌حساب افزوده شد. آن را با یک ردیف سند حسابداری قطعی تطبیق دهید.');
    }

    public function importStatement(Request $request, BankReconciliation $reconciliation, BankStatementImportService $service): RedirectResponse
    {
        $data = $request->validate([
            'statement_file' => ['required', 'file', 'max:5120', 'extensions:csv,txt,ofx'],
        ]);
        $result = $service->import($reconciliation, $data['statement_file'], (int) $request->user()->id);

        return back()->with('status', 'ورود اطلاعات انجام شد: '.$result['imported'].' ردیف افزوده شد، '.$result['duplicated'].' ردیف تکراری نادیده گرفته شد، '.$result['seen'].' ردیف خوانده شد.');
    }

    public function matchStatementLine(Request $request, BankStatementLine $line, BankReconciliationService $service): RedirectResponse
    {
        $data = $request->validate(['journal_line_id' => ['required', 'integer', 'exists:accounting_journal_lines,id']]);
        $service->match($line, AccountingJournalLine::query()->findOrFail($data['journal_line_id']), (int) $request->user()->id);

        return back()->with('status', 'ردیف صورت‌حساب با یک ردیف سند حسابداری قطعی تطبیق داده شد.');
    }

    public function complete(Request $request, BankReconciliation $reconciliation, BankReconciliationService $service): RedirectResponse
    {
        $service->complete($reconciliation, (int) $request->user()->id);

        return back()->with('status', 'تطبیق ردیف‌های صورت‌حساب تکمیل و قفل شد.');
    }
}
