<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupplierInvoice;
use App\Services\Accounting\JournalPostingService;
use App\Services\Accounting\SupplierInvoiceMatchingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplierInvoiceController extends Controller
{
    public function index(): View
    {
        return view('admin.supplier-invoices.index', [
            'invoices' => SupplierInvoice::query()->with(['supplier','purchaseOrder','lines.purchaseOrderLine.product','journal'])->latest('id')->limit(200)->get(),
        ]);
    }

    public function match(SupplierInvoice $invoice, Request $request, SupplierInvoiceMatchingService $service): RedirectResponse
    {
        $service->match($invoice, (int) $request->user()->id);

        return back()->with('status', 'Supplier invoice matched against posted goods receipts.');
    }

    public function post(SupplierInvoice $invoice, Request $request, SupplierInvoiceMatchingService $service, JournalPostingService $journals): RedirectResponse
    {
        $service->post($invoice, (int) $request->user()->id, $journals);

        return back()->with('status', 'Supplier invoice posted to accounts payable and GRNI ledger.');
    }
}
