<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CreditApplication;
use App\Models\CreditContract;
use App\Models\CreditInstallment;
use App\Models\CreditProduct;
use App\Models\Document;
use App\Models\CreditTransaction;
use App\Services\Credit\CreditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CreditController extends Controller
{
    public function index(Request $request): View
    {
        return view('account.credit.index', [
            'products' => CreditProduct::query()->where('is_active', true)->orderBy('name')->get(),
            'applications' => $request->user()->creditApplications()->with('product', 'contract')->latest()->paginate(15, ['*'], 'applications_page'),
            'contracts' => $request->user()->creditContracts()->with('product')->latest()->paginate(15, ['*'], 'contracts_page'),
        ]);
    }

    public function apply(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'credit_product_id' => ['required', 'integer', 'exists:credit_products,id'],
            'requested_principal' => ['required', 'numeric', 'gt:0', 'regex:/^\\d{1,15}(?:\\.\\d{1,9})?$/'],
            'requested_term_months' => ['required', 'integer', 'min:1', 'max:120'],
            'purpose' => ['required', 'string', 'min:5', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);
        $product = CreditProduct::query()->where('is_active', true)->findOrFail($data['credit_product_id']);
        $principal = \App\Support\DecimalAmount::normalize((string) $data['requested_principal']);
        abort_unless(\App\Support\DecimalAmount::compare($principal, (string) $product->minimum_principal) >= 0
            && \App\Support\DecimalAmount::compare($principal, (string) $product->maximum_principal) <= 0
            && $data['requested_term_months'] <= $product->maximum_term_months, 422, __('Requested amount or term is outside this product limits.'));

        $requestRecord = CreditApplication::query()->create([
            'application_number' => 'NX-CA-'.strtoupper(Str::random(12)),
            'user_id' => $request->user()->id,
            'credit_product_id' => $product->id,
            'requested_principal' => $principal,
            'requested_term_months' => $data['requested_term_months'],
            'purpose' => $data['purpose'],
            'status' => 'submitted',
        ]);
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $path = $file->store('documents/credit/'.date('Y/m'), 'local');
            abort_unless($path, 500, __('Document storage failed.'));
            try {
                Document::query()->create([
                    'documentable_type' => 'credit_application', 'documentable_id' => $requestRecord->id,
                    'uploaded_by' => $request->user()->id, 'title' => __('Credit application evidence'),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'storage_disk' => 'local', 'storage_path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'extension' => strtolower($file->getClientOriginalExtension()),
                    'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                    'category' => 'credit_application', 'visibility' => 'customer_shared',
                ]);
            } catch (\Throwable $exception) {
                Storage::disk('local')->delete($path);
                throw $exception;
            }
        }
        return redirect()->route('account.credit.index')->with('status', __('Credit application submitted for review: ').$requestRecord->application_number);
    }

    public function show(Request $request, CreditContract $contract): View
    {
        abort_unless((int) $contract->user_id === (int) $request->user()->id, 404);
        $contract->load(['product', 'installments', 'transactions.installment', 'transactions']);
        $documents = Document::query()->where('documentable_type', 'credit_contract')->where('documentable_id', $contract->id)->where('visibility', 'customer_shared')->latest()->get();
        $transactionDocuments = Document::query()->where('documentable_type', 'credit_transaction')->whereIn('documentable_id', $contract->transactions->pluck('id'))->where('visibility', 'customer_shared')->latest()->get()->groupBy('documentable_id');
        return view('account.credit.show', compact('contract', 'documents', 'transactionDocuments'));
    }

    public function recordPayment(Request $request, CreditContract $contract, CreditInstallment $installment, CreditService $credit): RedirectResponse
    {
        abort_unless((int) $contract->user_id === (int) $request->user()->id, 404);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'regex:/^\\d{1,15}(?:\\.\\d{1,9})?$/'],
            'external_reference' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);
        $transaction = $credit->recordInstallmentPayment($contract, $installment, (int) $request->user()->id, (string) $data['amount'], $data['external_reference'], $data['note'] ?? null);
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $path = $file->store('documents/credit/'.date('Y/m'), 'local');
            abort_unless($path, 500, __('Document storage failed.'));
            try {
                Document::query()->create([
                    'documentable_type' => 'credit_transaction', 'documentable_id' => $transaction->id,
                    'uploaded_by' => $request->user()->id, 'title' => __('Installment payment evidence'),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'storage_disk' => 'local', 'storage_path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'extension' => strtolower($file->getClientOriginalExtension()),
                    'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                    'category' => 'credit_payment', 'visibility' => 'customer_shared',
                ]);
            } catch (\Throwable $exception) {
                Storage::disk('local')->delete($path);
                throw $exception;
            }
        }
        return back()->with('status', __('Payment evidence submitted. The payment remains pending verification until reviewed by finance.'));
    }
}
