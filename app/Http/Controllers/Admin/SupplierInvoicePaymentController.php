<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountingBankAccount;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoicePayment;
use App\Services\Accounting\JournalPostingService;
use App\Services\Accounting\SupplierInvoicePaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierInvoicePaymentController extends Controller
{
    public function index(): View
    {
        $invoices = SupplierInvoice::query()->where('status', 'posted')
            ->with(['supplier','payments.bankAccount','payments.journal','payments.documents'])
            ->latest('id')->limit(300)->get();
        $banks = AccountingBankAccount::query()->where('is_active', true)->with('accountingAccount')->orderBy('bank_name')->get();
        return view('admin.supplier-payments.index', compact('invoices', 'banks'));
    }

    public function uploadRemittance(Request $request, SupplierInvoicePayment $payment): RedirectResponse
    {
        abort_unless($payment->status === 'posted', 422, 'فقط پرداخت‌های قطعی‌شده تأمین‌کننده می‌توانند مدرک حواله دریافت کنند.');
        $data = $request->validate([
            'file' => ['required','file','mimes:pdf,jpg,jpeg,png,webp','max:20480'],
            'description' => ['nullable','string','max:2000'],
        ]);
        $file = $request->file('file');
        $path = $file->store('documents/supplier-remittances/'.date('Y/m'), 'local');
        abort_unless($path, 500, 'ذخیره‌سازی خصوصی حواله ناموفق بود.');
        try {
            Document::query()->create([
                'documentable_type' => 'supplier_invoice_payment',
                'documentable_id' => $payment->id,
                'uploaded_by' => $request->user()->id,
                'title' => 'حواله تأمین‌کننده '.$payment->payment_reference,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                'storage_disk' => 'local',
                'storage_path' => $path,
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'extension' => strtolower($file->getClientOriginalExtension()),
                'size_bytes' => (int) $file->getSize(),
                'sha256' => hash_file('sha256', $file->getRealPath()),
                'category' => 'supplier_remittance',
                'description' => $data['description'] ?? null,
                'document_date' => $payment->payment_date,
                'visibility' => 'private',
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
        return back()->with('status', 'مدرک حواله به زونکن خصوصی پرداخت پیوست شد.');
    }

    public function store(Request $request, SupplierInvoicePaymentService $service, JournalPostingService $journals): RedirectResponse
    {
        $data = $request->validate([
            'supplier_invoice_id' => ['required','integer','exists:supplier_invoices,id'],
            'bank_account_id' => ['required','integer','exists:accounting_bank_accounts,id'],
            'payment_reference' => ['required','string','max:100'],
            'payment_method' => ['required','in:bank_transfer,cash,cheque,other'],
            'currency_code' => ['required','string','size:3'],
            'amount' => ['required','numeric','gt:0'],
            'exchange_rate_to_base' => ['required','numeric','gt:0'],
            'payment_date' => ['required','date'],
        ]);
        $service->recordAndPost($data, (int) $request->user()->id, $journals);
        return back()->with('status', 'پرداخت ثبت و سند حسابداری آن قطعی شد.');
    }
}
