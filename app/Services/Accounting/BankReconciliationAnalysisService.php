<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AccountingJournalLine;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Support\DecimalAmount;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class BankReconciliationAnalysisService
{
    /**
     * Suggestions are deliberately non-mutating. Only a unique exact candidate is suggested.
     */
    public function analyze(BankReconciliation $reconciliation): array
    {
        $reconciliation->loadMissing('bankAccount');
        $accountId = (int) $reconciliation->bankAccount->accounting_account_id;
        $currency = strtoupper($reconciliation->currency_code);
        $date = $reconciliation->statement_date->toDateString();

        $ledgerLines = AccountingJournalLine::query()
            ->where('account_id', $accountId)
            ->where('currency_code', $currency)
            ->whereHas('journal', fn ($query) => $query->where('status', 'posted')->whereDate('accounting_date', '<=', $date))
            ->get(['id', 'journal_id', 'debit', 'credit', 'currency_code']);

        $debits = '0';
        $credits = '0';
        foreach ($ledgerLines as $ledgerLine) {
            $debits = DecimalAmount::add($debits, (string) $ledgerLine->debit);
            $credits = DecimalAmount::add($credits, (string) $ledgerLine->credit);
        }

        $ledgerEnding = $this->signedDifference($debits, $credits);
        $statementEnding = (string) $reconciliation->statement_ending_balance;
        $balanceMatches = $this->signedEquals($ledgerEnding, $statementEnding);

        $suggestions = [];
        foreach ($reconciliation->lines as $statementLine) {
            if ($statementLine->matched_journal_line_id !== null) {
                $suggestions[$statementLine->id] = ['status' => 'matched', 'journal_line_id' => null, 'candidate_count' => 0];
                continue;
            }

            $candidates = $ledgerLines->filter(function (AccountingJournalLine $candidate) use ($statementLine): bool {
                $journal = $candidate->journal;
                if ($journal === null || $journal->accounting_date->toDateString() !== $statementLine->transaction_date->toDateString()) {
                    return false;
                }
                return $this->signedEquals(
                    $this->signedDifference((string) $candidate->debit, (string) $candidate->credit),
                    (string) $statementLine->signed_amount
                );
            });

            // Do not suggest a journal line already matched in another statement row.
            $alreadyMatched = BankStatementLine::query()
                ->where('matched_journal_line_id', '!=', null)
                ->pluck('matched_journal_line_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $candidates = $candidates->reject(fn (AccountingJournalLine $candidate) => in_array((int) $candidate->id, $alreadyMatched, true));

            $suggestions[$statementLine->id] = [
                'status' => $candidates->count() === 1 ? 'unique' : ($candidates->isEmpty() ? 'none' : 'ambiguous'),
                'journal_line_id' => $candidates->count() === 1 ? (int) $candidates->first()->id : null,
                'candidate_count' => $candidates->count(),
            ];
        }

        return [
            'ledger_ending_balance' => $ledgerEnding,
            'statement_ending_balance' => $statementEnding,
            'difference' => $this->signedDifference($statementEnding, $ledgerEnding),
            'balance_matches' => $balanceMatches,
            'ledger_lines_count' => $ledgerLines->count(),
            'suggestions' => $suggestions,
        ];
    }

    public function assertBalanceMatches(BankReconciliation $reconciliation): void
    {
        $analysis = $this->analyze($reconciliation->fresh(['bankAccount', 'lines']));
        if (! $analysis['balance_matches']) {
            throw ValidationException::withMessages([
                'reconciliation' => 'The statement ending balance does not equal the posted ledger balance. Difference: '.$analysis['difference'].' '.$reconciliation->currency_code.'. Post or correct the missing entries before completion.',
            ]);
        }
    }

    private function signedDifference(string $left, string $right): string
    {
        $leftNegative = str_starts_with($left, '-');
        $rightNegative = str_starts_with($right, '-');
        $leftAbs = $leftNegative ? substr($left, 1) : $left;
        $rightAbs = $rightNegative ? substr($right, 1) : $right;

        if ($leftNegative === $rightNegative) {
            $comparison = DecimalAmount::compare($leftAbs, $rightAbs);
            if ($comparison === 0) return '0.000000000';
            if ($leftNegative) {
                return '-'.($comparison > 0
                    ? DecimalAmount::subtract($leftAbs, $rightAbs)
                    : DecimalAmount::subtract($rightAbs, $leftAbs));
            }
            return $comparison > 0
                ? DecimalAmount::subtract($leftAbs, $rightAbs)
                : '-'.DecimalAmount::subtract($rightAbs, $leftAbs);
        }

        $sum = DecimalAmount::add($leftAbs, $rightAbs);
        return $leftNegative ? '-'.$sum : $sum;
    }

    private function signedEquals(string $left, string $right): bool
    {
        return $this->signedDifference($left, $right) === '0.000000000';
    }
}
