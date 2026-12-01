<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountingAccount;
use App\Models\AuditLog;
use App\Models\CreditApplication;
use App\Models\CreditContract;
use App\Models\CreditProduct;
use App\Models\CreditTransaction;
use App\Models\Document;
use App\Services\Accounting\JournalPostingService;
use App\Services\Credit\CreditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CreditController extends Controller
{
    public function index(): View
    {
        return view('admin.credit.index', [
            'products' => CreditProduct::query()->with(['loanReceivableAccount','cashAccount','interestIncomeAccount'])->orderBy('name')->get(),
            'applications' => CreditApplication::query()->with('user','product')->latest()->paginate(30),
            'transactions' => CreditTransaction::query()->with('contract.user','installment')->latest()->limit(50)->get(),
            'accounts' => AccountingAccount::query()->where('is_active', true)->where('allows_posting', true)->orderBy('code')->get(),
            'stats' => [
                'applications' => CreditApplication::query()->count(),
                'approved' => CreditContract::query()->count(),
                'active' => CreditContract::query()->where('status','active')->count(),
                'pending_transactions' => CreditTransaction::query()->where('status','pending_verification')->count(),
            ],
        ]);
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required','string','max:40','regex:/^[A-Za-z0-9._-]+$/','unique:credit_products,code'],
            'name' => ['required','string','max:160'],
            'currency_code' => ['required','string','size:3','regex:/^[A-Za-z]{3}$/', Rule::exists('platform_currencies','code')->where(fn ($query) => $query->where('is_active', true))],
            'minimum_principal' => ['required','numeric','gt:0','regex:/^\\d{1,15}(?:\\.\\d{1,9})?$/'],
            'maximum_principal' => ['required','numeric','gt:0','regex:/^\\d{1,15}(?:\\.\\d{1,9})?$/'],
            'monthly_interest_bps' => ['required','integer','min:0','max:9999'],
            'maximum_term_months' => ['required','integer','min:1','max:120'],
            'loan_receivable_account_id' => ['required','integer','exists:accounting_accounts,id','different:cash_account_id','different:interest_income_account_id'],
            'cash_account_id' => ['required','integer','exists:accounting_accounts,id','different:interest_income_account_id'],
            'interest_income_account_id' => ['required','integer','exists:accounting_accounts,id'],
            'terms' => ['nullable','string','max:10000'],
        ]);
        abort_unless(\App\Support\DecimalAmount::compare((string) $data['maximum_principal'], (string) $data['minimum_principal']) >= 0, 422, 'Maximum principal must not be below minimum principal.');
        $mapping = AccountingAccount::query()->where('is_active', true)->where('allows_posting', true)->whereIn('id', [$data['loan_receivable_account_id'],$data['cash_account_id'],$data['interest_income_account_id']])->get()->keyBy('id');
        abort_unless($mapping->count() === 3, 422);
        abort_unless($mapping[$data['loan_receivable_account_id']]->account_class === 'asset', 422, 'Loan receivable account must be an asset.');
        abort_unless($mapping[$data['cash_account_id']]->account_class === 'asset', 422, 'Cash/bank account must be an asset.');
        abort_unless($mapping[$data['interest_income_account_id']]->account_class === 'revenue', 422, 'Interest account must be revenue.');
        $product = CreditProduct::query()->create($data + ['is_active' => true, 'created_by' => $request->user()->id]);
        AuditLog::query()->create(['actor_user_id' => $request->user()->id, 'action' => 'credit.product.created', 'subject_type' => CreditProduct::class, 'subject_id' => $product->id, 'metadata' => ['code' => $product->code, 'currency_code' => $product->currency_code, 'monthly_interest_bps' => $product->monthly_interest_bps], 'ip_address' => $request->ip(), 'created_at' => now()]);
        return back()->with('status','Credit product created.');
    }

    public function toggleProduct(CreditProduct $product): RedirectResponse
    {
        $product->forceFill(['is_active' => ! $product->is_active])->save();
        AuditLog::query()->create(['actor_user_id' => request()->user()->id, 'action' => 'credit.product.status_changed', 'subject_type' => CreditProduct::class, 'subject_id' => $product->id, 'metadata' => ['is_active' => $product->is_active], 'ip_address' => request()->ip(), 'created_at' => now()]);
        return back()->with('status', 'Credit product status updated.');
    }

    public function showApplication(CreditApplication $application): View
    {
        $application->load('user','product','reviewer','contract.installments');
        $documents = DB::table('documents')->where('documentable_type','credit_application')->where('documentable_id',$application->id)->latest()->get();
        return view('admin.credit.application', compact('application','documents'));
    }

    public function approve(Request $request, CreditApplication $application, CreditService $credit): RedirectResponse
    {
        $data = $request->validate(['first_due_date' => ['required','date','after_or_equal:today'], 'review_note' => ['nullable','string','max:2000']]);
        $contract = $credit->approve($application, (int) $request->user()->id, $data['first_due_date'], $data['review_note'] ?? null);
        return redirect()->route('admin.credit.contracts.show',$contract)->with('status','Application approved. Contract and installment schedule created; no funds have been disbursed yet.');
    }

    public function reject(Request $request, CreditApplication $application, CreditService $credit): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required','string','min:5','max:2000']]);
        $credit->reject($application, (int) $request->user()->id, $data['reason']);
        return back()->with('status','Credit application rejected.');
    }

    public function showContract(CreditContract $contract): View
    {
        $contract->load(['user','product','application','installments','transactions.installment','transactions.verifier']);
        $documents = DB::table('documents')->where('documentable_type','credit_contract')->where('documentable_id',$contract->id)->latest()->get();
        $transactionDocuments = DB::table('documents')->where('documentable_type','credit_transaction')->whereIn('documentable_id',$contract->transactions->pluck('id'))->latest()->get()->groupBy('documentable_id');
        return view('admin.credit.contract', compact('contract','documents','transactionDocuments'));
    }

    public function recordDisbursement(Request $request, CreditContract $contract, CreditService $credit): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required','numeric','gt:0','regex:/^\\d{1,15}(?:\\.\\d{1,9})?$/'],'external_reference' => ['required','string','max:120'],'note' => ['nullable','string','max:1000'],'file' => ['nullable','file','mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt','max:20480']]);
        $transaction = $credit->recordDisbursement($contract,(int)$request->user()->id,(string)$data['amount'],$data['external_reference'],$data['note'] ?? null);
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $path = $file->store('documents/credit/'.date('Y/m'), 'local');
            abort_unless($path, 500, 'Document storage failed.');
            try {
                Document::query()->create([
                    'documentable_type' => 'credit_transaction', 'documentable_id' => $transaction->id,
                    'uploaded_by' => $request->user()->id, 'title' => 'Disbursement bank evidence',
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'storage_disk' => 'local', 'storage_path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'extension' => strtolower($file->getClientOriginalExtension()),
                    'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                    'category' => 'credit_disbursement', 'visibility' => 'customer_shared',
                ]);
            } catch (\Throwable $exception) {
                Storage::disk('local')->delete($path);
                throw $exception;
            }
        }
        return back()->with('status','Disbursement recorded and awaiting verification. It is not yet posted to accounting.');
    }

    public function verifyTransaction(Request $request, CreditTransaction $transaction, CreditService $credit, JournalPostingService $posting): RedirectResponse
    {
        $data = $request->validate(['exchange_rate' => ['required','numeric','gt:0','regex:/^\\d{1,15}(?:\\.\\d{1,9})?$/']]);
        $verified = $credit->verifyTransaction($transaction,(int)$request->user()->id,(string)$data['exchange_rate'],$posting);
        return back()->with('status','Transaction verified and posted to accounting journal #'.$verified->accounting_journal_id.'.');
    }

    public function rejectTransaction(Request $request, CreditTransaction $transaction, CreditService $credit): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required','string','min:5','max:1000']]);
        $credit->rejectTransaction($transaction,(int)$request->user()->id,$data['reason']);
        return back()->with('status','Credit transaction rejected.');
    }
}
