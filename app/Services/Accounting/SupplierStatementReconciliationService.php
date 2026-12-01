<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoicePayment;
use App\Models\SupplierStatement;
use App\Models\SupplierStatementLine;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SupplierStatementReconciliationService
{
    public function createDraft(array $data, int $actorId): SupplierStatement
    {
        $supplier = Supplier::query()->findOrFail($data['supplier_id']);
        $currency = strtoupper((string) $data['currency_code']);
        if ($currency !== strtoupper((string) $supplier->currency_code)) {
            throw ValidationException::withMessages(['currency_code' => 'ارز صورت‌حساب باید با ارز ثبت‌شده تأمین‌کننده یکسان باشد.']);
        }
        if ($data['period_end'] < $data['period_start']) {
            throw ValidationException::withMessages(['period_end' => 'پایان دوره نمی‌تواند قبل از شروع دوره باشد.']);
        }

        return SupplierStatement::query()->create([
            'supplier_id' => $supplier->id,
            'statement_reference' => trim($data['statement_reference']),
            'currency_code' => $currency,
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'opening_balance' => DecimalAmount::normalize((string) $data['opening_balance'], 9),
            'closing_balance' => DecimalAmount::normalize((string) $data['closing_balance'], 9),
            'status' => 'draft',
            'created_by' => $actorId,
        ]);
    }

    public function addLine(SupplierStatement $statement, array $data): SupplierStatementLine
    {
        return DB::transaction(function () use ($statement, $data): SupplierStatementLine {
            $locked = SupplierStatement::query()->whereKey($statement->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['statement' => 'صورت‌حساب تکمیل‌شده قابل تغییر نیست.']);
            }
            if ($data['transaction_date'] < $locked->period_start->toDateString()
                || $data['transaction_date'] > $locked->period_end->toDateString()) {
                throw ValidationException::withMessages(['transaction_date' => 'تاریخ ردیف خارج از بازه صورت‌حساب است.']);
            }
            $amount = DecimalAmount::normalize((string) $data['signed_amount'], 9);
            $validSign = ($data['entry_type'] === 'invoice' && DecimalAmount::compare($amount, '0', 9) > 0)
                || ($data['entry_type'] === 'payment' && DecimalAmount::compare($amount, '0', 9) < 0);
            if (! $validSign) {
                throw ValidationException::withMessages(['signed_amount' => 'فاکتور باید مثبت و پرداخت باید منفی وارد شود.']);
            }

            return $locked->lines()->create([
                'entry_type' => $data['entry_type'],
                'transaction_date' => $data['transaction_date'],
                'external_reference' => trim($data['external_reference']),
                'description' => $data['description'] ?? null,
                'signed_amount' => $amount,
            ]);
        });
    }

    public function matchLine(SupplierStatementLine $line, int $actorId): SupplierStatementLine
    {
        return DB::transaction(function () use ($line, $actorId): SupplierStatementLine {
            $lockedLine = SupplierStatementLine::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $statement = SupplierStatement::query()->whereKey($lockedLine->supplier_statement_id)->lockForUpdate()->firstOrFail();
            if ($statement->status !== 'draft' || $lockedLine->matched_supplier_invoice_id || $lockedLine->matched_supplier_invoice_payment_id) {
                throw ValidationException::withMessages(['line' => 'این ردیف قابل تطبیق نیست یا قبلاً تطبیق شده است.']);
            }

            if ($lockedLine->entry_type === 'invoice') {
                $invoice = SupplierInvoice::query()
                    ->where('supplier_id', $statement->supplier_id)
                    ->where('supplier_invoice_number', $lockedLine->external_reference)
                    ->where('status', 'posted')
                    ->lockForUpdate()->first();
                if (! $invoice
                    || strtoupper((string) $invoice->currency_code) !== strtoupper((string) $statement->currency_code)
                    || $invoice->invoice_date->toDateString() !== $lockedLine->transaction_date->toDateString()
                    || DecimalAmount::compare((string) $invoice->grand_total, (string) $lockedLine->signed_amount, 9) !== 0
                    || SupplierStatementLine::query()->where('matched_supplier_invoice_id', $invoice->id)->exists()) {
                    throw ValidationException::withMessages(['line' => 'فاکتور قطعی متناظر با شماره، تاریخ، ارز و مبلغ این ردیف پیدا نشد یا قبلاً تطبیق شده است.']);
                }
                $lockedLine->forceFill(['matched_supplier_invoice_id' => $invoice->id, 'matched_by' => $actorId, 'matched_at' => now()])->save();
            } else {
                $candidates = SupplierInvoicePayment::query()
                    ->whereHas('invoice', fn ($query) => $query->where('supplier_id', $statement->supplier_id))
                    ->where('payment_reference', $lockedLine->external_reference)
                    ->where('status', 'posted')
                    ->lockForUpdate()->get()
                    ->filter(fn (SupplierInvoicePayment $payment): bool =>
                        strtoupper((string) $payment->currency_code) === strtoupper((string) $statement->currency_code)
                        && $payment->payment_date->toDateString() === $lockedLine->transaction_date->toDateString()
                        && DecimalAmount::compare(DecimalAmount::subtract('0', (string) $payment->amount, 9), (string) $lockedLine->signed_amount, 9) === 0
                        && ! SupplierStatementLine::query()->where('matched_supplier_invoice_payment_id', $payment->id)->exists()
                    );
                if ($candidates->count() !== 1) {
                    throw ValidationException::withMessages(['line' => 'حواله قطعی یکتایی با شماره مرجع، تاریخ، ارز و مبلغ این ردیف پیدا نشد.']);
                }
                $payment = $candidates->first();
                $lockedLine->forceFill(['matched_supplier_invoice_payment_id' => $payment->id, 'matched_by' => $actorId, 'matched_at' => now()])->save();
            }

            return $lockedLine->fresh(['invoice','payment']);
        });
    }

    public function complete(SupplierStatement $statement, int $actorId): SupplierStatement
    {
        return DB::transaction(function () use ($statement, $actorId): SupplierStatement {
            $locked = SupplierStatement::query()->whereKey($statement->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'completed') {
                return $locked->fresh('lines');
            }
            $lines = $locked->lines()->lockForUpdate()->get();
            if ($lines->isEmpty() || $lines->contains(fn (SupplierStatementLine $line): bool => ! $line->matched_supplier_invoice_id && ! $line->matched_supplier_invoice_payment_id)) {
                throw ValidationException::withMessages(['statement' => 'برای تکمیل، همه ردیف‌های صورت‌حساب باید با فاکتور یا پرداخت قطعی تطبیق داده شوند.']);
            }
            $calculated = (string) $locked->opening_balance;
            foreach ($lines as $line) {
                $calculated = DecimalAmount::add($calculated, (string) $line->signed_amount, 9);
            }
            if (DecimalAmount::compare($calculated, (string) $locked->closing_balance, 9) !== 0) {
                throw ValidationException::withMessages(['closing_balance' => 'مانده پایانی صورت‌حساب با مانده افتتاحیه و ردیف‌های تطبیق‌یافته برابر نیست.']);
            }
            $locked->forceFill(['status' => 'completed','completed_by' => $actorId,'completed_at' => now()])->save();
            return $locked->fresh('lines');
        });
    }
}
