<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Supplier;
use App\Models\SupplierStatement;
use App\Models\SupplierStatementLine;
use App\Services\Accounting\SupplierStatementReconciliationService;
use App\Services\Accounting\SupplierStatementCsvImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;

class SupplierStatementController extends Controller
{
    public function index(): View
    {
        return view('admin.supplier-statements.index', [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'statements' => SupplierStatement::query()->with(['supplier','lines.invoice','lines.payment','import'])->latest('id')->limit(100)->get(),
        ]);
    }

    public function store(Request $request, SupplierStatementReconciliationService $service): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required','integer','exists:suppliers,id'],
            'statement_reference' => ['required','string','max:100'],
            'currency_code' => ['required','string','size:3'],
            'period_start' => ['required','date'],
            'period_end' => ['required','date','after_or_equal:period_start'],
            'opening_balance' => ['required','numeric'],
            'closing_balance' => ['required','numeric'],
        ]);
        $service->createDraft($data, (int) $request->user()->id);
        return back()->with('status', 'صورت‌حساب تأمین‌کننده ایجاد شد.');
    }


    public function importCsv(Request $request, SupplierStatementCsvImportService $importer): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required','integer','exists:suppliers,id'],
            'statement_reference' => ['required','string','max:100'],
            'currency_code' => ['required','string','size:3'],
            'period_start' => ['required','date'],
            'period_end' => ['required','date','after_or_equal:period_start'],
            'opening_balance' => ['required','numeric'],
            'closing_balance' => ['required','numeric'],
            'file' => ['required','file','mimes:csv,txt','max:10240'],
        ]);
        $importer->import($request->file('file'), $data, (int) $request->user()->id);
        return back()->with('status', 'فایل CSV به‌صورت خصوصی ذخیره و ردیف‌های آن وارد پیش‌نویس شدند.');
    }


    public function downloadSource(SupplierStatement $statement)
    {
        $import = $statement->import()->firstOrFail();
        abort_unless(Storage::disk('local')->exists($import->storage_path), 404);
        return Storage::disk('local')->download($import->storage_path, $import->original_name);
    }

    public function addLine(Request $request, SupplierStatement $statement, SupplierStatementReconciliationService $service): RedirectResponse
    {
        $data = $request->validate([
            'entry_type' => ['required','in:invoice,payment'],
            'transaction_date' => ['required','date'],
            'external_reference' => ['required','string','max:100'],
            'description' => ['nullable','string','max:500'],
            'signed_amount' => ['required','numeric','not_in:0'],
        ]);
        $service->addLine($statement, $data);
        return back()->with('status', 'ردیف صورت‌حساب ثبت شد.');
    }

    public function matchLine(SupplierStatementLine $line, Request $request, SupplierStatementReconciliationService $service): RedirectResponse
    {
        $service->matchLine($line, (int) $request->user()->id);
        return back()->with('status', 'ردیف صورت‌حساب با سابقه داخلی تطبیق داده شد.');
    }

    public function complete(SupplierStatement $statement, Request $request, SupplierStatementReconciliationService $service): RedirectResponse
    {
        $service->complete($statement, (int) $request->user()->id);
        return back()->with('status', 'صورت‌حساب با موفقیت تطبیق و قفل شد.');
    }
}
