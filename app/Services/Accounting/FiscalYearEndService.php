<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\PlatformCurrency;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class FiscalYearEndService
{
    public function close(AccountingFiscalYear $year, int $retainedEarningsAccountId, int $actorId): ?AccountingJournal
    {
        return DB::transaction(function () use ($year, $retainedEarningsAccountId, $actorId): AccountingJournal {
            $lockedYear = AccountingFiscalYear::query()->lockForUpdate()->findOrFail($year->id);
            if ($lockedYear->status !== 'open') {
                throw new RuntimeException('Only an open fiscal year can be closed.');
            }

            $periods = $lockedYear->periods()->orderBy('starts_on')->lockForUpdate()->get();
            if ($periods->isEmpty()) {
                throw ValidationException::withMessages(['fiscal_year' => 'The fiscal year has no accounting periods.']);
            }
            $lastPeriod = $periods->last();
            if ($lastPeriod->status !== 'open' || $lastPeriod->ends_on->toDateString() !== $lockedYear->ends_on->toDateString()) {
                throw ValidationException::withMessages(['fiscal_year' => 'The final period must remain open and end on the fiscal-year end date. Close all earlier periods first.']);
            }
            if ($periods->slice(0, -1)->contains(fn (AccountingPeriod $period): bool => $period->status !== 'closed')) {
                throw ValidationException::withMessages(['fiscal_year' => 'Close every period except the final period before year-end closing.']);
            }
            if ($lockedYear->journals()->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages(['fiscal_year' => 'Draft journals must be posted or removed before year-end closing.']);
            }

            $existing = AccountingJournal::query()
                ->where('source_type', 'fiscal_year_closing')
                ->where('source_id', $lockedYear->id)
                ->first();
            if ($existing) {
                throw ValidationException::withMessages(['fiscal_year' => 'A year-end closing journal already exists for this fiscal year.']);
            }

            $retained = AccountingAccount::query()->lockForUpdate()->findOrFail($retainedEarningsAccountId);
            if (! $retained->is_active || ! $retained->allows_posting
                || $retained->account_class !== 'equity' || $retained->normal_balance !== 'credit') {
                throw ValidationException::withMessages(['retained_earnings_account_id' => 'Select an active posting equity account with a credit normal balance.']);
            }
            $baseCurrency = $lockedYear->base_currency_code
                ? PlatformCurrency::query()->where('code', $lockedYear->base_currency_code)->first()
                : null;
            if (! $baseCurrency) {
                throw ValidationException::withMessages(['fiscal_year' => 'This fiscal year has no base-currency snapshot. Set up a new fiscal year with a configured base currency; do not infer historical currency.']);
            }

            $incomeBalances = DB::table('accounting_journal_lines as line')
                ->join('accounting_journals as journal', 'journal.id', '=', 'line.journal_id')
                ->join('accounting_accounts as account', 'account.id', '=', 'line.account_id')
                ->where('journal.status', 'posted')
                ->where('journal.fiscal_year_id', $lockedYear->id)
                ->whereIn('account.account_class', ['revenue', 'expense', 'cost'])
                ->groupBy('account.id', 'account.code', 'account.name', 'account.account_class')
                ->orderBy('account.code')
                ->select('account.id', 'account.code', 'account.name', 'account.account_class')
                ->selectRaw('SUM(line.base_debit) AS debit_total')
                ->selectRaw('SUM(line.base_credit) AS credit_total')
                ->get();

            $lines = [];
            $closingDebits = '0.000000000';
            $closingCredits = '0.000000000';
            foreach ($incomeBalances as $balance) {
                $debit = (string) $balance->debit_total;
                $credit = (string) $balance->credit_total;
                $isRevenue = $balance->account_class === 'revenue';
                if ($isRevenue && DecimalAmount::compare($credit, $debit) >= 0) {
                    $amount = DecimalAmount::subtract($credit, $debit);
                    $lineDebit = $amount; $lineCredit = '0';
                } elseif ($isRevenue) {
                    $amount = DecimalAmount::subtract($debit, $credit);
                    $lineDebit = '0'; $lineCredit = $amount;
                } elseif (DecimalAmount::compare($debit, $credit) >= 0) {
                    $amount = DecimalAmount::subtract($debit, $credit);
                    $lineDebit = '0'; $lineCredit = $amount;
                } else {
                    $amount = DecimalAmount::subtract($credit, $debit);
                    $lineDebit = $amount; $lineCredit = '0';
                }
                if (DecimalAmount::compare($amount, '0') === 0) continue;
                $closingDebits = DecimalAmount::add($closingDebits, $lineDebit);
                $closingCredits = DecimalAmount::add($closingCredits, $lineCredit);
                $lines[] = $this->line((int) $balance->id, $baseCurrency->code, $lineDebit, $lineCredit, 'Year-end close '.$balance->code);
            }

            if (DecimalAmount::compare($closingDebits, $closingCredits) > 0) {
                $offset = DecimalAmount::subtract($closingDebits, $closingCredits);
                $lines[] = $this->line($retained->id, $baseCurrency->code, '0', $offset, 'Transfer net income to retained earnings');
            } elseif (DecimalAmount::compare($closingCredits, $closingDebits) > 0) {
                $offset = DecimalAmount::subtract($closingCredits, $closingDebits);
                $lines[] = $this->line($retained->id, $baseCurrency->code, $offset, '0', 'Transfer net loss to retained earnings');
            }

            if (count($lines) >= 2) {
                $journal = app(JournalPostingService::class)->createDraft([
                    'period_id' => $lastPeriod->id,
                    'journal_number' => 'YE-CLOSE-'.$lockedYear->code,
                    'document_date' => $lockedYear->ends_on->toDateString(),
                    'accounting_date' => $lockedYear->ends_on->toDateString(),
                    'source_type' => 'fiscal_year_closing',
                    'source_id' => $lockedYear->id,
                    'description' => 'Fiscal year closing '.$lockedYear->code,
                    'created_by' => $actorId,
                ], $lines);
                $journal = app(JournalPostingService::class)->post($journal, $actorId);
            } else {
                $journal = null;
            }

            $lastPeriod->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $actorId])->save();
            $lockedYear->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $actorId])->save();

            return $journal;
        }, 3);
    }

    public function createOpeningBalances(AccountingFiscalYear $nextYear, AccountingFiscalYear $previousYear, int $actorId): AccountingJournal
    {
        return DB::transaction(function () use ($nextYear, $previousYear, $actorId): AccountingJournal {
            $next = AccountingFiscalYear::query()->lockForUpdate()->findOrFail($nextYear->id);
            $previous = AccountingFiscalYear::query()->lockForUpdate()->findOrFail($previousYear->id);
            if ($next->status !== 'open' || $previous->status !== 'closed'
                || $previous->ends_on->copy()->addDay()->toDateString() !== $next->starts_on->toDateString()
                || ! $next->base_currency_code || $next->base_currency_code !== $previous->base_currency_code) {
                throw ValidationException::withMessages(['fiscal_year' => 'Opening balances require the immediately preceding fiscal year to be closed and dates to be consecutive.']);
            }
            if (AccountingJournal::query()->where('source_type', 'fiscal_year_opening')->where('source_id', $next->id)->exists()) {
                throw ValidationException::withMessages(['fiscal_year' => 'Opening balances have already been posted for this fiscal year.']);
            }
            $period = $next->periods()->whereDate('starts_on', '<=', $next->starts_on)->whereDate('ends_on', '>=', $next->starts_on)->first();
            if (! $period || $period->status !== 'open') {
                throw ValidationException::withMessages(['fiscal_year' => 'The first period of the new fiscal year must be open.']);
            }
            $baseCurrency = PlatformCurrency::query()->where('code', $next->base_currency_code)->first();
            if (! $baseCurrency) {
                throw ValidationException::withMessages(['fiscal_year' => 'The new fiscal year base-currency snapshot is unavailable.']);
            }

            $balances = DB::table('accounting_journal_lines as line')
                ->join('accounting_journals as journal', 'journal.id', '=', 'line.journal_id')
                ->join('accounting_accounts as account', 'account.id', '=', 'line.account_id')
                ->where('journal.status', 'posted')
                ->whereDate('journal.accounting_date', '<=', $previous->ends_on->toDateString())
                ->whereIn('account.account_class', ['asset', 'liability', 'equity'])
                ->where('account.allows_posting', true)
                ->groupBy('account.id', 'account.code', 'account.account_class')
                ->orderBy('account.code')
                ->select('account.id', 'account.code', 'account.account_class')
                ->selectRaw('SUM(line.base_debit) AS debit_total')
                ->selectRaw('SUM(line.base_credit) AS credit_total')
                ->get();

            $lines = [];
            $debitTotal = '0.000000000';
            $creditTotal = '0.000000000';
            foreach ($balances as $balance) {
                $debit = (string) $balance->debit_total;
                $credit = (string) $balance->credit_total;
                $comparison = DecimalAmount::compare($debit, $credit);
                if ($comparison === 0) continue;
                $openingDebit = $comparison > 0 ? DecimalAmount::subtract($debit, $credit) : '0';
                $openingCredit = $comparison < 0 ? DecimalAmount::subtract($credit, $debit) : '0';
                $debitTotal = DecimalAmount::add($debitTotal, $openingDebit);
                $creditTotal = DecimalAmount::add($creditTotal, $openingCredit);
                $lines[] = $this->line((int) $balance->id, $baseCurrency->code, $openingDebit, $openingCredit, 'Opening balance '.$balance->code);
            }
            if (count($lines) < 2 || DecimalAmount::compare($debitTotal, $creditTotal) !== 0) {
                throw ValidationException::withMessages(['fiscal_year' => 'Prior-year balance sheet balances do not balance. Review year-end closing and ledger adjustments before opening the new year.']);
            }

            $journal = app(JournalPostingService::class)->createDraft([
                'period_id' => $period->id,
                'journal_number' => 'YE-OPEN-'.$next->code,
                'document_date' => $next->starts_on->toDateString(),
                'accounting_date' => $next->starts_on->toDateString(),
                'source_type' => 'fiscal_year_opening',
                'source_id' => $next->id,
                'description' => 'Opening balances from '.$previous->code,
                'created_by' => $actorId,
            ], $lines);

            return app(JournalPostingService::class)->post($journal, $actorId);
        }, 3);
    }

    private function line(int $accountId, string $currency, string $debit, string $credit, string $description): array
    {
        return [
            'account_id' => $accountId,
            'currency_code' => $currency,
            'debit' => $debit,
            'credit' => $credit,
            'base_debit' => $debit,
            'base_credit' => $credit,
            'exchange_rate' => '1',
            'description' => $description,
        ];
    }
}
