<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\AccountingBankAccount;
use App\\Models\\SupplierInvoice;
use App\\Models\\SupplierInvoicePayment;
use App\\Services\\Accounting\\JournalPostingService;
use App\\Services\\Accounting\\SupplierInvoicePaymentService;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\View\\View;

class SupplierInvoicePaymentController extends Controller
{
    public function index(): View
    {
        $invoices = SupplierInvoice::query()->where('status', 'posted')
            ->with(['supplier','payments.bankAccount','payments.journal'])
            ->latest('id')->limit(300)->get();
        $banks = AccountingBankAccount::query()->where('is_active', true)->with('accountingAccount')->orderBy('bank_name')->get();
        return view('admin.supplier-payments.index', compact('invoices', 'banks'));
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
