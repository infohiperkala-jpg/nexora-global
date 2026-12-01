<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\AccountingJournalLine;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class BankReconciliationService
{
    public function __construct(private readonly BankReconciliationAnalysisService $analysisService) {}

    public function match(BankStatementLine $statementLine, AccountingJournalLine $journalLine, int $actorId): BankStatementLine
    {
        return DB::transaction(function () use ($statementLine, $journalLine, $actorId): BankStatementLine {
            $line = BankStatementLine::query()->lockForUpdate()->findOrFail($statementLine->id);
            $reconciliation = BankReconciliation::query()->lockForUpdate()->with('bankAccount')->findOrFail($line->bank_reconciliation_id);
            $bookLine = AccountingJournalLine::query()->lockForUpdate()
                ->with('journal')
                ->findOrFail($journalLine->id);

            if ($reconciliation->status !== 'draft' || $line->matched_journal_line_id !== null) {
                throw new RuntimeException('Only unmatched lines in a draft reconciliation can be matched.');
            }
            if ($bookLine->journal?->status !== 'posted') {
                throw ValidationException::withMessages(['journal_line' => 'Only posted journal lines can be reconciled.']);
            }
            if ((int) $bookLine->account_id !== (int) $reconciliation->bankAccount->accounting_account_id) {
                throw ValidationException::withMessages(['journal_line' => 'The journal line belongs to a different bank ledger account.']);
            }
            if (strtoupper($bookLine->currency_code) !== strtoupper($reconciliation->currency_code)) {
                throw ValidationException::withMessages(['journal_line' => 'Bank statement and journal line currencies do not match.']);
            }
            if ($bookLine->journal->accounting_date->toDateString() !== $line->transaction_date->toDateString()) {
                throw ValidationException::withMessages(['journal_line' => 'Transaction dates do not match exactly.']);
            }
            $statementAmount = (string) $line->signed_amount;
            $statementIsNegative = str_starts_with($statementAmount, '-');
            $statementAbsolute = $statementIsNegative ? substr($statementAmount, 1) : $statementAmount;
            $debit = (string) $bookLine->debit;
            $credit = (string) $bookLine->credit;
            $bookIsNegative = DecimalAmount::compare($credit, '0') > 0;
            $bookAbsolute = $bookIsNegative ? $credit : $debit;
            $matched = $statementIsNegative === $bookIsNegative
                && DecimalAmount::compare($statementAbsolute, $bookAbsolute) === 0;
            if (! $matched) {
                throw ValidationException::withMessages(['journal_line' => 'Signed statement amount must equal the journal line transaction-currency net amount.']);
            }
            $line->forceFill([
                'matched_journal_line_id' => $bookLine->id,
                'matched_by' => $actorId,
                'matched_at' => now(),
            ])->save();

            return $line->fresh(['matchedJournalLine.journal']);
        }, 3);
    }

    public function complete(BankReconciliation $reconciliation, int $actorId): BankReconciliation
    {
        return DB::transaction(function () use ($reconciliation, $actorId): BankReconciliation {
            $locked = BankReconciliation::query()->lockForUpdate()->findOrFail($reconciliation->id);
            if ($locked->status !== 'draft') {
                throw new RuntimeException('Only draft reconciliations can be completed.');
            }
            if ($locked->lines()->doesntExist()) {
                throw ValidationException::withMessages(['reconciliation' => 'Add statement lines before completing reconciliation.']);
            }
            if ($locked->lines()->whereNull('matched_journal_line_id')->exists()) {
                throw ValidationException::withMessages(['reconciliation' => 'Every imported statement line must be matched before completion.']);
            }
            $this->analysisService->assertBalanceMatches($locked);
            $locked->forceFill([
                'status' => 'completed',
                'completed_by' => $actorId,
                'completed_at' => now(),
            ])->save();

            return $locked->fresh(['bankAccount', 'lines']);
        }, 3);
    }
}
