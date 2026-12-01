<?php

declare(strict_types=1);

namespace App\Services\Credit;

use App\Models\AccountingAccount;
use App\Models\AuditLog;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\CreditApplication;
use App\Models\CreditContract;
use App\Models\CreditInstallment;
use App\Models\CreditProduct;
use App\Models\CreditTransaction;
use App\Services\Accounting\JournalPostingService;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CreditService
{
    public function approve(CreditApplication $application, int $actorId, string $firstDueDate, ?string $reviewNote = null): CreditContract
    {
        return DB::transaction(function () use ($application, $actorId, $firstDueDate, $reviewNote): CreditContract {
            $locked = CreditApplication::query()->lockForUpdate()->findOrFail($application->id);
            if (! in_array($locked->status, ['submitted', 'under_review'], true)) {
                throw new RuntimeException('Only submitted or under-review applications can be approved.');
            }
            $product = CreditProduct::query()->lockForUpdate()->findOrFail($locked->credit_product_id);
            $principal = DecimalAmount::normalize((string) $locked->requested_principal);
            if (! $product->is_active
                || DecimalAmount::compare($principal, (string) $product->minimum_principal) < 0
                || DecimalAmount::compare($principal, (string) $product->maximum_principal) > 0
                || $locked->requested_term_months < 1
                || $locked->requested_term_months > $product->maximum_term_months) {
                throw ValidationException::withMessages(['application' => 'Application no longer matches the active credit product limits.']);
            }

            $rate = '0.'.str_pad((string) $product->monthly_interest_bps, 4, '0', STR_PAD_LEFT).'00000';
            $monthlyInterest = DecimalAmount::multiply($principal, $rate);
            $interestTotal = DecimalAmount::multiply($monthlyInterest, (string) $locked->requested_term_months);
            $totalDue = DecimalAmount::add($principal, $interestTotal);
            $contract = CreditContract::query()->create([
                'contract_number' => 'NX-CR-'.strtoupper(Str::random(12)),
                'credit_application_id' => $locked->id,
                'user_id' => $locked->user_id,
                'credit_product_id' => $product->id,
                'loan_receivable_account_id' => $product->loan_receivable_account_id,
                'cash_account_id' => $product->cash_account_id,
                'interest_income_account_id' => $product->interest_income_account_id,
                'currency_code' => $product->currency_code,
                'principal_amount' => $principal,
                'monthly_interest_bps_snapshot' => (string) $product->monthly_interest_bps,
                'total_interest' => $interestTotal,
                'total_due' => $totalDue,
                'term_months' => $locked->requested_term_months,
                'first_due_date' => $firstDueDate,
                'status' => 'approved_pending_disbursement',
                'approved_by' => $actorId,
                'approved_at' => now(),
            ]);

            $principalBase = DecimalAmount::divideByInteger($principal, $locked->requested_term_months);
            $interestBase = DecimalAmount::divideByInteger($interestTotal, $locked->requested_term_months);
            $remainingPrincipal = $principal;
            $remainingInterest = $interestTotal;
            $due = \Carbon\CarbonImmutable::parse($firstDueDate)->startOfDay();

            for ($number = 1; $number <= $locked->requested_term_months; $number++) {
                $principalDue = $number === $locked->requested_term_months ? $remainingPrincipal : $principalBase;
                $interestDue = $number === $locked->requested_term_months ? $remainingInterest : $interestBase;
                $contract->installments()->create([
                    'installment_number' => $number,
                    'due_date' => $due->toDateString(),
                    'principal_due' => $principalDue,
                    'interest_due' => $interestDue,
                    'total_due' => DecimalAmount::add($principalDue, $interestDue),
                    'principal_paid' => '0',
                    'interest_paid' => '0',
                    'status' => 'scheduled',
                ]);
                $remainingPrincipal = DecimalAmount::subtract($remainingPrincipal, $principalDue);
                $remainingInterest = DecimalAmount::subtract($remainingInterest, $interestDue);
                $due = $due->addMonthNoOverflow();
            }

            $locked->forceFill(['status' => 'approved', 'review_note' => $reviewNote, 'reviewed_by' => $actorId, 'reviewed_at' => now()])->save();
            AuditLog::query()->create(['actor_user_id' => $actorId, 'action' => 'credit.application.approved', 'subject_type' => CreditApplication::class, 'subject_id' => $locked->id, 'metadata' => ['contract_id' => $contract->id, 'contract_number' => $contract->contract_number, 'principal' => $principal, 'currency_code' => $product->currency_code, 'total_interest' => $interestTotal, 'total_due' => $totalDue], 'created_at' => now()]);
            return $contract->load('installments');
        }, 3);
    }

    public function reject(CreditApplication $application, int $actorId, string $reason): CreditApplication
    {
        return DB::transaction(function () use ($application, $actorId, $reason): CreditApplication {
            $locked = CreditApplication::query()->lockForUpdate()->findOrFail($application->id);
            if (! in_array($locked->status, ['submitted', 'under_review'], true)) {
                throw new RuntimeException('Only submitted or under-review applications can be rejected.');
            }
            $locked->forceFill(['status' => 'rejected', 'review_note' => $reason, 'reviewed_by' => $actorId, 'reviewed_at' => now()])->save();
            AuditLog::query()->create(['actor_user_id' => $actorId, 'action' => 'credit.application.rejected', 'subject_type' => CreditApplication::class, 'subject_id' => $locked->id, 'metadata' => ['reason' => $reason], 'created_at' => now()]);
            return $locked;
        }, 3);
    }

    public function recordDisbursement(CreditContract $contract, int $actorId, string $amount, string $reference, ?string $note = null): CreditTransaction
    {
        return DB::transaction(function () use ($contract, $actorId, $amount, $reference, $note): CreditTransaction {
            $locked = CreditContract::query()->lockForUpdate()->findOrFail($contract->id);
            if ($locked->status !== 'approved_pending_disbursement') {
                throw new RuntimeException('This contract is not awaiting disbursement.');
            }
            $pendingDisbursement = $locked->transactions()->where('transaction_type', 'disbursement')->whereIn('status', ['pending_verification', 'verified'])->lockForUpdate()->exists();
            if ($pendingDisbursement) throw new RuntimeException('A disbursement has already been recorded for this contract.');
            $normalized = DecimalAmount::normalize($amount);
            if (DecimalAmount::compare($normalized, (string) $locked->principal_amount) !== 0) {
                throw ValidationException::withMessages(['amount' => 'Disbursement must match the approved principal exactly.']);
            }
            $transaction = $locked->transactions()->create([
                'transaction_number' => 'NX-CTX-'.strtoupper(Str::random(12)),
                'transaction_type' => 'disbursement',
                'amount' => $normalized,
                'currency_code' => $locked->currency_code,
                'external_reference' => $reference,
                'status' => 'pending_verification',
                'note' => $note,
                'recorded_by' => $actorId,
            ]);
            AuditLog::query()->create(['actor_user_id' => $actorId, 'action' => 'credit.disbursement.recorded', 'subject_type' => CreditTransaction::class, 'subject_id' => $transaction->id, 'metadata' => ['contract_id' => $locked->id, 'amount' => $normalized, 'currency_code' => $locked->currency_code, 'external_reference' => $reference], 'created_at' => now()]);
            return $transaction;
        }, 3);
    }

    public function recordInstallmentPayment(CreditContract $contract, CreditInstallment $installment, int $actorId, string $amount, string $reference, ?string $note = null): CreditTransaction
    {
        return DB::transaction(function () use ($contract, $installment, $actorId, $amount, $reference, $note): CreditTransaction {
            $locked = CreditContract::query()->lockForUpdate()->findOrFail($contract->id);
            if ($locked->status !== 'active') {
                throw new RuntimeException('Payments can only be recorded against an active, disbursed contract.');
            }
            $line = CreditInstallment::query()->where('credit_contract_id', $locked->id)->lockForUpdate()->findOrFail($installment->id);
            if ($line->status === 'paid') {
                throw new RuntimeException('This installment is already paid.');
            }
            $normalized = DecimalAmount::normalize($amount);
            $principalOutstanding = DecimalAmount::subtract((string) $line->principal_due, (string) $line->principal_paid);
            $interestOutstanding = DecimalAmount::subtract((string) $line->interest_due, (string) $line->interest_paid);
            $outstanding = DecimalAmount::add($principalOutstanding, $interestOutstanding);
            $reserved = '0.000000000';
            foreach ($line->transactions()->where('status', 'pending_verification')->lockForUpdate()->get() as $pendingPayment) {
                $reserved = DecimalAmount::add($reserved, (string) $pendingPayment->amount);
            }
            $availableToSubmit = DecimalAmount::subtract($outstanding, $reserved);
            if (DecimalAmount::compare($normalized, '0') <= 0 || DecimalAmount::compare($normalized, $availableToSubmit) > 0) {
                throw ValidationException::withMessages(['amount' => 'Payment must be positive and cannot exceed this installment outstanding amount.']);
            }
            $transaction = $locked->transactions()->create([
                'transaction_number' => 'NX-CTX-'.strtoupper(Str::random(12)),
                'credit_installment_id' => $line->id,
                'transaction_type' => 'installment_payment',
                'amount' => $normalized,
                'currency_code' => $locked->currency_code,
                'external_reference' => $reference,
                'status' => 'pending_verification',
                'note' => $note,
                'recorded_by' => $actorId,
            ]);
            AuditLog::query()->create(['actor_user_id' => $actorId, 'action' => 'credit.installment_payment.recorded', 'subject_type' => CreditTransaction::class, 'subject_id' => $transaction->id, 'metadata' => ['contract_id' => $locked->id, 'installment_id' => $line->id, 'amount' => $normalized, 'currency_code' => $locked->currency_code, 'external_reference' => $reference], 'created_at' => now()]);
            return $transaction;
        }, 3);
    }

    public function verifyTransaction(CreditTransaction $transaction, int $actorId, string $exchangeRate, JournalPostingService $posting): CreditTransaction
    {
        return DB::transaction(function () use ($transaction, $actorId, $exchangeRate, $posting): CreditTransaction {
            $locked = CreditTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if ($locked->status !== 'pending_verification') {
                throw new RuntimeException('Only pending credit transactions can be verified.');
            }
            $contract = CreditContract::query()->lockForUpdate()->findOrFail($locked->credit_contract_id);
            $rate = DecimalAmount::normalize($exchangeRate, 9);
            if (DecimalAmount::compare($rate, '0') <= 0) {
                throw ValidationException::withMessages(['exchange_rate' => 'A positive base-currency exchange rate is required.']);
            }

            $date = now()->toDateString();
            $period = AccountingPeriod::query()->where('status', 'open')->whereDate('starts_on', '<=', $date)->whereDate('ends_on', '>=', $date)->lockForUpdate()->first();
            if (! $period) throw new RuntimeException('No open accounting period exists for the verification date.');
            $year = AccountingFiscalYear::query()->lockForUpdate()->findOrFail($period->fiscal_year_id);
            if ($year->status !== 'open') throw new RuntimeException('The fiscal year is closed.');

            $cash = AccountingAccount::query()->findOrFail($contract->cash_account_id);
            $receivable = AccountingAccount::query()->findOrFail($contract->loan_receivable_account_id);
            $income = AccountingAccount::query()->findOrFail($contract->interest_income_account_id);
            if (! $cash->is_active || ! $cash->allows_posting || ! $receivable->is_active || ! $receivable->allows_posting || ! $income->is_active || ! $income->allows_posting) {
                throw new RuntimeException('A configured credit accounting account is inactive or cannot receive postings.');
            }

            $amount = DecimalAmount::normalize((string) $locked->amount);
            $principalComponent = '0.000000000';
            $interestComponent = '0.000000000';
            $lines = [];
            $baseAmount = DecimalAmount::multiply($amount, $rate);
            if ($locked->transaction_type === 'disbursement') {
                if ($contract->status !== 'approved_pending_disbursement' || DecimalAmount::compare($amount, (string) $contract->principal_amount) !== 0) {
                    throw new RuntimeException('Disbursement does not match the approved contract.');
                }
                $principalComponent = $amount;
                $lines = [
                    ['account_id' => $receivable->id, 'currency_code' => $contract->currency_code, 'debit' => $amount, 'credit' => '0', 'base_debit' => $baseAmount, 'base_credit' => '0', 'exchange_rate' => $rate, 'party_type' => 'customer', 'party_id' => $contract->user_id, 'description' => 'Credit principal disbursed'],
                    ['account_id' => $cash->id, 'currency_code' => $contract->currency_code, 'debit' => '0', 'credit' => $amount, 'base_debit' => '0', 'base_credit' => $baseAmount, 'exchange_rate' => $rate, 'description' => 'Credit disbursement bank/cash'],
                ];
            } elseif ($locked->transaction_type === 'installment_payment') {
                if ($contract->status !== 'active' || ! $locked->credit_installment_id) throw new RuntimeException('Installment payment is not valid for this contract.');
                $installment = CreditInstallment::query()->where('credit_contract_id', $contract->id)->lockForUpdate()->findOrFail($locked->credit_installment_id);
                $principalOutstanding = DecimalAmount::subtract((string) $installment->principal_due, (string) $installment->principal_paid);
                $interestOutstanding = DecimalAmount::subtract((string) $installment->interest_due, (string) $installment->interest_paid);
                $outstanding = DecimalAmount::add($principalOutstanding, $interestOutstanding);
                if (DecimalAmount::compare($amount, $outstanding) > 0) throw new RuntimeException('Installment outstanding changed; review this payment again.');
                $interestComponent = DecimalAmount::compare($amount, $interestOutstanding) <= 0 ? $amount : $interestOutstanding;
                $principalComponent = DecimalAmount::subtract($amount, $interestComponent);
                $basePrincipal = DecimalAmount::multiply($principalComponent, $rate);
                $baseInterest = DecimalAmount::multiply($interestComponent, $rate);
                $baseAmount = DecimalAmount::add($basePrincipal, $baseInterest);
                $lines[] = ['account_id' => $cash->id, 'currency_code' => $contract->currency_code, 'debit' => $amount, 'credit' => '0', 'base_debit' => $baseAmount, 'base_credit' => '0', 'exchange_rate' => $rate, 'party_type' => 'customer', 'party_id' => $contract->user_id, 'description' => 'Installment receipt'];
                if (DecimalAmount::compare($principalComponent, '0') > 0) $lines[] = ['account_id' => $receivable->id, 'currency_code' => $contract->currency_code, 'debit' => '0', 'credit' => $principalComponent, 'base_debit' => '0', 'base_credit' => $basePrincipal, 'exchange_rate' => $rate, 'party_type' => 'customer', 'party_id' => $contract->user_id, 'description' => 'Principal collected'];
                if (DecimalAmount::compare($interestComponent, '0') > 0) $lines[] = ['account_id' => $income->id, 'currency_code' => $contract->currency_code, 'debit' => '0', 'credit' => $interestComponent, 'base_debit' => '0', 'base_credit' => $baseInterest, 'exchange_rate' => $rate, 'description' => 'Interest income collected'];
                $installment->forceFill([
                    'principal_paid' => DecimalAmount::add((string) $installment->principal_paid, $principalComponent),
                    'interest_paid' => DecimalAmount::add((string) $installment->interest_paid, $interestComponent),
                ])->save();
                $installment->refresh();
                $isPaid = DecimalAmount::compare((string) $installment->principal_paid, (string) $installment->principal_due) === 0
                    && DecimalAmount::compare((string) $installment->interest_paid, (string) $installment->interest_due) === 0;
                $installment->forceFill(['status' => $isPaid ? 'paid' : 'partial'])->save();
            } else {
                throw new RuntimeException('Unsupported credit transaction type.');
            }

            $journal = $posting->createDraft([
                'period_id' => $period->id,
                'journal_number' => 'CR-'.$locked->transaction_number,
                'document_date' => $date,
                'accounting_date' => $date,
                'description' => 'Credit '.$locked->transaction_type.' '.$contract->contract_number,
                'source_type' => 'credit_transaction',
                'source_id' => $locked->id,
                'created_by' => $actorId,
            ], $lines);
            $posted = $posting->post($journal, $actorId);

            if ($locked->transaction_type === 'disbursement') {
                $contract->forceFill(['status' => 'active', 'disbursed_by' => $actorId, 'disbursed_at' => now()])->save();
            } else {
                $remaining = $contract->installments()->where('status', '<>', 'paid')->exists();
                if (! $remaining) $contract->forceFill(['status' => 'closed'])->save();
            }

            $locked->forceFill([
                'status' => 'verified',
                'principal_component' => $principalComponent,
                'interest_component' => $interestComponent,
                'exchange_rate' => $rate,
                'accounting_journal_id' => $posted->id,
                'verified_by' => $actorId,
                'verified_at' => now(),
            ])->save();
            AuditLog::query()->create(['actor_user_id' => $actorId, 'action' => 'credit.transaction.verified', 'subject_type' => CreditTransaction::class, 'subject_id' => $locked->id, 'metadata' => ['contract_id' => $contract->id, 'journal_id' => $posted->id, 'amount' => $amount, 'principal_component' => $principalComponent, 'interest_component' => $interestComponent, 'exchange_rate' => $rate], 'created_at' => now()]);

            return $locked->fresh(['contract', 'installment', 'verifier']);
        }, 3);
    }

    public function rejectTransaction(CreditTransaction $transaction, int $actorId, string $reason): CreditTransaction
    {
        return DB::transaction(function () use ($transaction, $actorId, $reason): CreditTransaction {
            $locked = CreditTransaction::query()->lockForUpdate()->findOrFail($transaction->id);
            if ($locked->status !== 'pending_verification') throw new RuntimeException('Only pending credit transactions can be rejected.');
            $locked->forceFill(['status' => 'rejected', 'verified_by' => $actorId, 'verified_at' => now(), 'note' => $reason])->save();
            AuditLog::query()->create(['actor_user_id' => $actorId, 'action' => 'credit.transaction.rejected', 'subject_type' => CreditTransaction::class, 'subject_id' => $locked->id, 'metadata' => ['reason' => $reason], 'created_at' => now()]);
            return $locked;
        }, 3);
    }
}
