<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\InventoryAccountMapping;
use App\Models\SupplierInvoiceAccountMapping;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseReceiptLine;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoiceLine;
use App\Models\SupplierInvoiceReceiptAllocation;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class SupplierInvoiceMatchingService
{
    private function rateAtCostPrecision(string $rate): string
    {
        $normalized = DecimalAmount::normalize($rate, 12);
        [$whole, $fraction] = explode('.', $normalized, 2);
        $rounded = $whole.'.'.substr($fraction, 0, 9);
        if ((int) $fraction[9] >= 5) {
            $rounded = DecimalAmount::add($rounded, '0.000000001', 9);
        }

        return $rounded;
    }

    public function createDraft(array $header, array $lines, int $actorId): SupplierInvoice
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'فاکتور تأمین‌کننده حداقل باید یک قلم داشته باشد.']);
        }

        return DB::transaction(function () use ($header, $lines, $actorId): SupplierInvoice {
            $order = PurchaseOrder::query()->whereKey($header['purchase_order_id'])->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, ['approved', 'partially_received', 'received'], true)) {
                throw ValidationException::withMessages(['purchase_order_id' => 'فقط سفارش خرید تأییدشده قابل فاکتور شدن است.']);
            }
            $supplier = Supplier::query()->whereKey($order->supplier_id)->firstOrFail();
            if ((int) $supplier->store_id !== (int) $order->store_id) {
                throw ValidationException::withMessages(['supplier' => 'تأمین‌کننده به این فروشگاه تعلق ندارد.']);
            }
            $currency = strtoupper((string) $header['currency_code']);
            if ($currency !== strtoupper((string) $order->currency_code)) {
                throw ValidationException::withMessages(['currency_code' => 'ارز فاکتور باید با ارز سفارش خرید یکسان باشد.']);
            }
            $rate = DecimalAmount::normalize((string) $header['exchange_rate_to_base'], 12);
            if (DecimalAmount::compare($rate, '0', 12) <= 0) {
                throw ValidationException::withMessages(['exchange_rate_to_base' => 'نرخ تبدیل باید مثبت باشد.']);
            }

            $subtotal = '0.000000000';
            $seen = [];
            $invoice = SupplierInvoice::query()->create([
                'store_id' => $order->store_id,
                'supplier_id' => $supplier->id,
                'purchase_order_id' => $order->id,
                'supplier_invoice_number' => trim($header['supplier_invoice_number']),
                'status' => 'draft',
                'currency_code' => $currency,
                'invoice_date' => $header['invoice_date'],
                'due_date' => $header['due_date'] ?? null,
                'exchange_rate_to_base' => $rate,
                'tax_total' => '0.000000000',
                'grand_total' => '0.000000000',
                'tax_status' => 'not_assessed',
                'created_by' => $actorId,
            ]);

            foreach ($lines as $item) {
                $orderLine = PurchaseOrderLine::query()->where('purchase_order_id', $order->id)->whereKey($item['purchase_order_line_id'])->firstOrFail();
                if (isset($seen[$orderLine->id])) {
                    throw ValidationException::withMessages(['lines' => 'هر ردیف سفارش فقط یک بار در فاکتور وارد شود.']);
                }
                $seen[$orderLine->id] = true;
                $quantity = (int) $item['invoiced_quantity'];
                if ($quantity < 1 || $quantity > (int) $orderLine->ordered_quantity) {
                    throw ValidationException::withMessages(['lines' => 'تعداد فاکتور برای ردیف سفارش معتبر نیست.']);
                }
                $unitCost = DecimalAmount::normalize((string) $item['unit_cost'], 9);
                $lineSubtotal = DecimalAmount::multiply($unitCost, (string) $quantity, 9);
                $subtotal = DecimalAmount::add($subtotal, $lineSubtotal, 9);
                $invoice->lines()->create([
                    'purchase_order_line_id' => $orderLine->id,
                    'invoiced_quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'line_subtotal' => $lineSubtotal,
                ]);
            }

            $invoice->forceFill(['subtotal' => $subtotal, 'grand_total' => $subtotal])->save();

            return $invoice->load('lines.purchaseOrderLine');
        }, 3);
    }

    public function match(SupplierInvoice $invoice, int $actorId): SupplierInvoice
    {
        return DB::transaction(function () use ($invoice, $actorId): SupplierInvoice {
            $locked = SupplierInvoice::query()->whereKey($invoice->id)->lockForUpdate()->with('lines')->firstOrFail();
            if ($locked->status !== 'draft' || $locked->lines->isEmpty()) {
                throw ValidationException::withMessages(['invoice' => 'فقط پیش‌نویس غیرخالی قابل تطبیق است.']);
            }
            if (DecimalAmount::compare((string) $locked->tax_total, '0') !== 0) {
                throw ValidationException::withMessages(['tax_total' => 'تا زمان راه‌اندازی قواعد مالیات و حساب مالیات خرید، فاکتور دارای مالیات قابل ثبت نیست.']);
            }

            $order = PurchaseOrder::query()->whereKey($locked->purchase_order_id)->lockForUpdate()->firstOrFail();
            $grniBaseTotal = '0.000000000';
            foreach ($locked->lines as $invoiceLine) {
                $orderLine = PurchaseOrderLine::query()->whereKey($invoiceLine->purchase_order_line_id)->where('purchase_order_id', $order->id)->firstOrFail();
                $receiptLines = PurchaseReceiptLine::query()
                    ->whereHas('receipt', fn ($query) => $query->where('purchase_order_id', $order->id)->where('status', 'posted'))
                    ->where('purchase_order_line_id', $orderLine->id)
                    ->orderBy('purchase_receipt_id')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $remaining = (int) $invoiceLine->invoiced_quantity;
                foreach ($receiptLines as $receiptLine) {
                    if ($remaining === 0) {
                        break;
                    }
                    $alreadyMatched = (int) SupplierInvoiceReceiptAllocation::query()
                        ->where('purchase_receipt_line_id', $receiptLine->id)
                        ->sum('matched_quantity');
                    $available = (int) $receiptLine->received_quantity - $alreadyMatched;
                    if ($available <= 0) {
                        continue;
                    }
                    $allocated = min($remaining, $available);
                    if ($receiptLine->base_line_value === null || (int) $receiptLine->received_quantity < 1) {
                        throw new RuntimeException('Posted receipt is missing its inventory valuation snapshot.');
                    }
                    $previousAllocations = SupplierInvoiceReceiptAllocation::query()->where('purchase_receipt_line_id', $receiptLine->id)->get();
                    $previousValue = '0.000000000';
                    foreach ($previousAllocations as $previousAllocation) {
                        $previousValue = DecimalAmount::add($previousValue, (string) $previousAllocation->grni_base_value, 9);
                    }
                    $remainingValue = DecimalAmount::subtract((string) $receiptLine->base_line_value, $previousValue, 9);
                    $grniValue = $allocated === $available
                        ? $remainingValue
                        : DecimalAmount::multiply(
                            DecimalAmount::divideByInteger($remainingValue, $available, 9),
                            (string) $allocated,
                            9
                        );
                    SupplierInvoiceReceiptAllocation::query()->create([
                        'supplier_invoice_line_id' => $invoiceLine->id,
                        'purchase_receipt_line_id' => $receiptLine->id,
                        'matched_quantity' => $allocated,
                        'grni_base_value' => $grniValue,
                    ]);
                    $grniBaseTotal = DecimalAmount::add($grniBaseTotal, $grniValue, 9);
                    $remaining -= $allocated;
                }
                if ($remaining > 0) {
                    throw ValidationException::withMessages(['invoice' => 'تعداد فاکتور از مقدار دریافت‌شده و فاکتور‌نشده بیشتر است. ابتدا رسید کالا را ثبت کنید یا تعداد فاکتور را اصلاح کنید.']);
                }
            }

            $invoiceBaseTotal = DecimalAmount::multiply((string) $locked->subtotal, $this->rateAtCostPrecision((string) $locked->exchange_rate_to_base), 9);
            if (DecimalAmount::compare($invoiceBaseTotal, '0') <= 0 || DecimalAmount::compare($grniBaseTotal, '0') <= 0) {
                throw ValidationException::withMessages(['invoice' => 'مبلغ پایه فاکتور و GRNI باید مثبت باشند.']);
            }
            $variance = DecimalAmount::compare($invoiceBaseTotal, $grniBaseTotal) >= 0
                ? DecimalAmount::subtract($invoiceBaseTotal, $grniBaseTotal, 9)
                : DecimalAmount::subtract($grniBaseTotal, $invoiceBaseTotal, 9);

            $locked->forceFill([
                'status' => 'matched',
                'matched_grni_base_total' => $grniBaseTotal,
                'invoice_base_total' => $invoiceBaseTotal,
                'price_variance_base_total' => $variance,
                'matched_by' => $actorId,
                'matched_at' => now(),
            ])->save();

            return $locked->fresh(['lines.allocations', 'purchaseOrder.supplier']);
        }, 3);
    }

    public function post(SupplierInvoice $invoice, int $actorId, JournalPostingService $journals): SupplierInvoice
    {
        return DB::transaction(function () use ($invoice, $actorId, $journals): SupplierInvoice {
            $locked = SupplierInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'posted') {
                return $locked->fresh(['journal.lines', 'lines.allocations']);
            }
            if ($locked->status !== 'matched') {
                throw ValidationException::withMessages(['invoice' => 'ابتدا فاکتور را با رسیدهای ثبت‌شده تطبیق دهید.']);
            }
            if (DecimalAmount::compare((string) $locked->tax_total, '0') !== 0) {
                throw ValidationException::withMessages(['tax_total' => 'ثبت مالیات خرید تا زمان پیکربندی حساب مالیات متوقف است.']);
            }

            $inventoryMapping = InventoryAccountMapping::query()->where('store_id', $locked->store_id)->with('grniAccount')->first();
            $mapping = SupplierInvoiceAccountMapping::query()->where('store_id', $locked->store_id)->first();
            if (! $inventoryMapping || ! $mapping || ! $mapping->accounts_payable_account_id) {
                throw ValidationException::withMessages(['accounting' => 'حساب پرداختنی تأمین‌کنندگان را در نگاشت حسابداری فروشگاه تعریف کنید.']);
            }
            $grni = $inventoryMapping->grniAccount;
            $payable = AccountingAccount::query()->find($mapping->accounts_payable_account_id);
            $varianceAccount = $mapping->purchase_price_variance_account_id
                ? AccountingAccount::query()->find($mapping->purchase_price_variance_account_id)
                : null;
            foreach ([$grni, $payable] as $account) {
                if (! $account || ! $account->is_active || ! $account->allows_posting) {
                    throw ValidationException::withMessages(['accounting' => 'حساب GRNI و حساب پرداختنی باید فعال و قابل ثبت باشند.']);
                }
            }
            if ($grni->id === $payable->id || $payable->account_class !== 'liability') {
                throw ValidationException::withMessages(['accounting' => 'حساب پرداختنی باید یک حساب بدهی مستقل از GRNI باشد.']);
            }

            $variance = (string) $locked->price_variance_base_total;
            if (DecimalAmount::compare($variance, '0') > 0
                && (! $varianceAccount || ! $varianceAccount->is_active || ! $varianceAccount->allows_posting || $varianceAccount->account_class !== 'expense'
                    || in_array($varianceAccount->id, [$grni->id, $payable->id], true))) {
                throw ValidationException::withMessages(['accounting' => 'برای اختلاف قیمت، حساب هزینه/اختلاف خرید فعال و قابل ثبت تعریف کنید.']);
            }

            $date = $locked->invoice_date->toDateString();
            $period = AccountingPeriod::query()->where('status', 'open')
                ->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)
                ->with('fiscalYear')->first();
            if (! $period || ! $period->fiscalYear || $period->fiscalYear->status !== 'open') {
                throw ValidationException::withMessages(['accounting' => 'برای تاریخ فاکتور دوره مالی باز وجود ندارد.']);
            }
            $baseCurrency = strtoupper((string) $period->fiscalYear->base_currency_code);
            $order = PurchaseOrder::query()->whereKey($locked->purchase_order_id)->firstOrFail();
            if ($baseCurrency === '' || $baseCurrency !== strtoupper((string) $order->base_currency_code)) {
                throw ValidationException::withMessages(['accounting' => 'ارز پایه سال مالی با ارز پایه سفارش خرید یکسان نیست.']);
            }

            $vendorProfileId = Store::query()->whereKey($locked->store_id)->value('vendor_profile_id');
            $lines = [[
                'account_id' => $grni->id,
                'currency_code' => $baseCurrency,
                'debit' => (string) $locked->matched_grni_base_total,
                'credit' => '0',
                'base_debit' => (string) $locked->matched_grni_base_total,
                'base_credit' => '0',
                'exchange_rate' => '1',
                'description' => 'Clear GRNI for supplier invoice '.$locked->supplier_invoice_number,
                'party_type' => 'vendor',
                'party_id' => $vendorProfileId,
            ]];

            $varianceValue = (string) $locked->price_variance_base_total;
            $invoiceValue = (string) $locked->invoice_base_total;
            $grniValue = (string) $locked->matched_grni_base_total;
            $invoiceHigher = DecimalAmount::compare($invoiceValue, $grniValue) > 0;
            if (DecimalAmount::compare($varianceValue, '0') > 0 && $invoiceHigher) {
                $lines[] = [
                    'account_id' => $varianceAccount->id, 'currency_code' => $baseCurrency,
                    'debit' => $varianceValue, 'credit' => '0',
                    'base_debit' => $varianceValue, 'base_credit' => '0', 'exchange_rate' => '1',
                    'description' => 'Supplier invoice price variance '.$locked->supplier_invoice_number,
                    'party_type' => 'vendor', 'party_id' => $vendorProfileId,
                ];
            }

            $lines[] = [
                'account_id' => $payable->id, 'currency_code' => $baseCurrency,
                'debit' => '0', 'credit' => $invoiceValue,
                'base_debit' => '0', 'base_credit' => $invoiceValue, 'exchange_rate' => '1',
                'description' => 'Accounts payable '.$locked->supplier_invoice_number,
                'party_type' => 'vendor', 'party_id' => $vendorProfileId,
            ];

            if (DecimalAmount::compare($varianceValue, '0') > 0 && ! $invoiceHigher) {
                $lines[] = [
                    'account_id' => $varianceAccount->id, 'currency_code' => $baseCurrency,
                    'debit' => '0', 'credit' => $varianceValue,
                    'base_debit' => '0', 'base_credit' => $varianceValue, 'exchange_rate' => '1',
                    'description' => 'Supplier invoice price variance '.$locked->supplier_invoice_number,
                    'party_type' => 'vendor', 'party_id' => $vendorProfileId,
                ];
            }

            $existing = AccountingJournal::query()->where('source_type', 'supplier_invoice')->where('source_id', $locked->id)->first();
            if ($existing) {
                $journal = $existing->status === 'posted' ? $existing : $journals->post($existing, $actorId);
            } else {
                $journal = $journals->createDraft([
                    'fiscal_year_id' => $period->fiscal_year_id,
                    'period_id' => $period->id,
                    'journal_number' => 'APINV-'.$locked->id,
                    'document_date' => $date,
                    'accounting_date' => $date,
                    'source_type' => 'supplier_invoice',
                    'source_id' => $locked->id,
                    'description' => 'Supplier invoice '.$locked->supplier_invoice_number,
                    'created_by' => $actorId,
                ], $lines);
                $journal = $journals->post($journal, $actorId);
            }

            $locked->forceFill([
                'status' => 'posted',
                'accounting_journal_id' => $journal->id,
                'posted_by' => $actorId,
                'posted_at' => now(),
            ])->save();

            return $locked->fresh(['journal.lines', 'lines.allocations']);
        }, 3);
    }
}
