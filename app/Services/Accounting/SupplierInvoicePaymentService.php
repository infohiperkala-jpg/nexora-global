<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AccountingAccount;
use App\Models\AccountingBankAccount;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\Store;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoicePayment;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SupplierInvoicePaymentService
{
    // Payment-time FX remeasurement is intentionally blocked until gain/loss accounts and policy are configured.

    public function recordAndPost(array $data, int $actorId, JournalPostingService $journals): SupplierInvoicePayment
    {
        return DB::transaction(function () use ($data, $actorId, $journals): SupplierInvoicePayment {
            $invoice = SupplierInvoice::query()->whereKey($data['supplier_invoice_id'])->lockForUpdate()->firstOrFail();
            if ($invoice->status !== 'posted') {
                throw ValidationException::withMessages(['supplier_invoice_id' => 'فقط فاکتور ثبت‌شده در حساب پرداختنی قابل پرداخت است.']);
            }
            $existingPayment = SupplierInvoicePayment::query()->where('supplier_invoice_id', $invoice->id)->where('payment_reference', trim($data['payment_reference']))->first();
            if ($existingPayment) {
                $sameRequest = DecimalAmount::compare((string) $existingPayment->amount, (string) $data['amount'], 9) === 0
                    && (int) $existingPayment->bank_account_id === (int) $data['bank_account_id']
                    && $existingPayment->payment_date->toDateString() === $data['payment_date']
                    && $existingPayment->payment_method === $data['payment_method']
                    && strtoupper((string) $existingPayment->currency_code) === strtoupper((string) $data['currency_code'])
                    && DecimalAmount::compare((string) $existingPayment->exchange_rate_to_base, (string) $data['exchange_rate_to_base'], 12) === 0;
                if ($sameRequest && $existingPayment->status === 'posted') {
                    return $existingPayment->fresh(['invoice','bankAccount','journal']);
                }
                throw ValidationException::withMessages(['payment_reference' => 'این مرجع پرداخت قبلاً برای این فاکتور استفاده شده است.']);
            }
            $amount = DecimalAmount::normalize((string) $data['amount'], 9);
            if (DecimalAmount::compare($amount, '0') <= 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ پرداخت باید مثبت باشد.']);
            }
            $currency = strtoupper((string) $invoice->currency_code);
            $rate = DecimalAmount::normalize((string) $invoice->exchange_rate_to_base, 12);
            if (strtoupper((string) $data['currency_code']) !== $currency
                || DecimalAmount::compare(DecimalAmount::normalize((string) $data['exchange_rate_to_base'], 12), $rate, 12) !== 0) {
                throw ValidationException::withMessages(['exchange_rate_to_base' => 'در این نسخه پرداخت باید با ارز و نرخ تبدیل ثبت‌شده روی فاکتور انجام شود؛ تسعیر و سود/زیان ارز هنوز فعال نیست.']);
            }

            $payments = SupplierInvoicePayment::query()->where('supplier_invoice_id', $invoice->id)->where('status', 'posted')->lockForUpdate()->get();
            $paid = '0.000000000';
            $paidBase = '0.000000000';
            foreach ($payments as $payment) {
                $paid = DecimalAmount::add($paid, (string) $payment->amount, 9);
                $paidBase = DecimalAmount::add($paidBase, (string) $payment->base_amount, 9);
            }
            $remaining = DecimalAmount::subtract((string) $invoice->grand_total, $paid, 9);
            if (DecimalAmount::compare($amount, $remaining, 9) > 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ پرداخت از مانده فاکتور بیشتر است.']);
            }

            $bank = AccountingBankAccount::query()->whereKey($data['bank_account_id'])->where('is_active', true)->with('accountingAccount')->lockForUpdate()->firstOrFail();
            $bankLedger = $bank->accountingAccount;
            $period = AccountingPeriod::query()->where('status', 'open')
                ->whereDate('starts_on', '<=', $data['payment_date'])->whereDate('ends_on', '>=', $data['payment_date'])
                ->with('fiscalYear')->lockForUpdate()->first();
            if (! $period || ! $period->fiscalYear || $period->fiscalYear->status !== 'open') {
                throw ValidationException::withMessages(['payment_date' => 'برای تاریخ پرداخت دوره مالی باز وجود ندارد.']);
            }
            $baseCurrency = strtoupper((string) $period->fiscalYear->base_currency_code);
            if (! $bankLedger || ! $bankLedger->is_active || ! $bankLedger->allows_posting
                || $bankLedger->account_class !== 'asset'
                || strtoupper((string) $bank->currency_code) !== $baseCurrency
                || strtoupper((string) $period->fiscalYear->base_currency_code) !== strtoupper((string) $this->baseCurrencyForInvoice($invoice))) {
                throw ValidationException::withMessages(['bank_account_id' => 'حساب بانکی باید فعال، قابل ثبت، از نوع دارایی و با ارز پایه فاکتور/دوره مالی یکسان باشد.']);
            }

            $invoiceBase = (string) $invoice->invoice_base_total;
            $newPaid = DecimalAmount::add($paid, $amount, 9);
            $isFinal = DecimalAmount::compare($newPaid, (string) $invoice->grand_total, 9) === 0;
            $baseAmount = $isFinal
                ? DecimalAmount::subtract($invoiceBase, $paidBase, 9)
                : DecimalAmount::multiply($amount, $this->rateAtCostPrecision($rate), 9);
            if (DecimalAmount::compare($baseAmount, '0') <= 0) {
                throw ValidationException::withMessages(['amount' => 'مبلغ پایه پرداخت معتبر نیست.']);
            }

            $mapping = \App\Models\SupplierInvoiceAccountMapping::query()->where('store_id', $invoice->store_id)->first();
            $ap = $mapping ? AccountingAccount::query()->find($mapping->accounts_payable_account_id) : null;
            if (! $ap || ! $ap->is_active || ! $ap->allows_posting || $ap->account_class !== 'liability' || $ap->id === $bankLedger->id) {
                throw ValidationException::withMessages(['accounting' => 'نگاشت حساب پرداختنی معتبر و فعال نیست.']);
            }
            $vendorProfileId = Store::query()->whereKey($invoice->store_id)->value('vendor_profile_id');
            $lines = [
                ['account_id' => $ap->id, 'currency_code' => $baseCurrency, 'debit' => $baseAmount, 'credit' => '0', 'base_debit' => $baseAmount, 'base_credit' => '0', 'exchange_rate' => '1', 'description' => 'Supplier payment '.$data['payment_reference'], 'party_type' => 'vendor', 'party_id' => $vendorProfileId],
                ['account_id' => $bankLedger->id, 'currency_code' => $baseCurrency, 'debit' => '0', 'credit' => $baseAmount, 'base_debit' => '0', 'base_credit' => $baseAmount, 'exchange_rate' => '1', 'description' => 'Supplier payment '.$data['payment_reference'], 'party_type' => 'vendor', 'party_id' => $vendorProfileId],
            ];
            $payment = SupplierInvoicePayment::query()->create([
                'supplier_invoice_id' => $invoice->id,
                'bank_account_id' => $bank->id,
                'payment_reference' => trim($data['payment_reference']),
                'payment_method' => $data['payment_method'],
                'currency_code' => $currency,
                'amount' => $amount,
                'exchange_rate_to_base' => $rate,
                'base_amount' => $baseAmount,
                'payment_date' => $data['payment_date'],
                'status' => 'draft',
                'recorded_by' => $actorId,
            ]);
            $journal = AccountingJournal::query()->where('source_type', 'supplier_invoice_payment')->where('source_id', $payment->id)->first();
            if (! $journal) {
                $journal = $journals->createDraft([
                    'fiscal_year_id' => $period->fiscal_year_id,
                    'period_id' => $period->id,
                    'journal_number' => 'APPAY-'.$payment->id,
                    'document_date' => $data['payment_date'],
                    'accounting_date' => $data['payment_date'],
                    'source_type' => 'supplier_invoice_payment',
                    'source_id' => $payment->id,
                    'description' => 'Payment of supplier invoice '.$invoice->supplier_invoice_number,
                    'created_by' => $actorId,
                ], $lines);
            }
            $journal = $journals->post($journal, $actorId);
            $payment->forceFill(['status' => 'posted', 'accounting_journal_id' => $journal->id, 'posted_at' => now()])->save();

            return $payment->fresh(['invoice','bankAccount','journal']);
        }, 3);
    }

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

    private function baseCurrencyForInvoice(SupplierInvoice $invoice): string
    {
        return strtoupper((string) \App\Models\PurchaseOrder::query()->whereKey($invoice->purchase_order_id)->value('base_currency_code'));
    }
}
