<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class FinancialStatementReportService
{
    public function build(string $from, string $to): array
    {
        if ($from > $to) {
            throw new InvalidArgumentException('Report start date must not be after end date.');
        }

        $balances = DB::table('accounting_accounts as account')
            ->leftJoin('accounting_journal_lines as line', 'line.account_id', '=', 'account.id')
            ->leftJoin('accounting_journals as journal', function ($join) use ($to): void {
                $join->on('journal.id', '=', 'line.journal_id')
                    ->where('journal.status', '=', 'posted')
                    ->whereDate('journal.accounting_date', '<=', $to);
            })
            ->where('account.allows_posting', true)
            ->groupBy('account.id', 'account.code', 'account.name', 'account.account_class', 'account.normal_balance')
            ->orderBy('account.code')
            ->select([
                'account.id', 'account.code', 'account.name',
                'account.account_class', 'account.normal_balance',
            ])
            ->selectRaw('COALESCE(SUM(CASE WHEN journal.id IS NOT NULL THEN line.base_debit ELSE 0 END), 0) AS debit_total')
            ->selectRaw('COALESCE(SUM(CASE WHEN journal.id IS NOT NULL THEN line.base_credit ELSE 0 END), 0) AS credit_total')
            ->get();

        $trialBalance = $balances->map(function ($account): object {
            [$side, $amount] = $this->net((string) $account->debit_total, (string) $account->credit_total);
            $account->balance_side = $side;
            $account->balance = $amount;
            return $account;
        });

        $incomeAccounts = $trialBalance->whereIn('account_class', ['revenue', 'expense', 'cost'])->values();
        $incomeRows = $incomeAccounts->map(function ($account) use ($from, $to): object {
            $totals = DB::table('accounting_journal_lines as line')
                ->join('accounting_journals as journal', 'journal.id', '=', 'line.journal_id')
                ->where('journal.status', 'posted')
                ->where('line.account_id', $account->id)
                ->whereDate('journal.accounting_date', '>=', $from)
                ->whereDate('journal.accounting_date', '<=', $to)
                ->selectRaw('COALESCE(SUM(line.base_debit), 0) AS debit_total')
                ->selectRaw('COALESCE(SUM(line.base_credit), 0) AS credit_total')
                ->first();
            $debit = (string) ($totals->debit_total ?? '0');
            $credit = (string) ($totals->credit_total ?? '0');
            $account->period_amount = in_array($account->account_class, ['revenue'], true)
                ? $this->signedDifference($credit, $debit)
                : $this->signedDifference($debit, $credit);
            return $account;
        });

        $revenue = $this->signedSum($incomeRows->where('account_class', 'revenue')->pluck('period_amount')->all());
        $expenses = $this->signedSum($incomeRows->whereIn('account_class', ['expense', 'cost'])->pluck('period_amount')->all());
        $netIncome = $this->signedSubtract($revenue, $expenses);

        $cumulativeIncomeRows = DB::table('accounting_journal_lines as line')
            ->join('accounting_journals as journal', 'journal.id', '=', 'line.journal_id')
            ->join('accounting_accounts as account', 'account.id', '=', 'line.account_id')
            ->where('journal.status', 'posted')
            ->whereDate('journal.accounting_date', '<=', $to)
            ->whereIn('account.account_class', ['revenue', 'expense', 'cost'])
            ->groupBy('account.account_class')
            ->select('account.account_class')
            ->selectRaw('COALESCE(SUM(line.base_debit), 0) AS debit_total')
            ->selectRaw('COALESCE(SUM(line.base_credit), 0) AS credit_total')
            ->get();
        $cumulativeRevenue = $this->signedSum($cumulativeIncomeRows->where('account_class', 'revenue')->map(fn ($row) => $this->signedDifference((string) $row->credit_total, (string) $row->debit_total))->all());
        $cumulativeExpenses = $this->signedSum($cumulativeIncomeRows->whereIn('account_class', ['expense', 'cost'])->map(fn ($row) => $this->signedDifference((string) $row->debit_total, (string) $row->credit_total))->all());
        $cumulativeNetIncome = $this->signedSubtract($cumulativeRevenue, $cumulativeExpenses);

        $balanceSheet = $trialBalance->whereIn('account_class', ['asset', 'liability', 'equity'])->values();
        $assets = $this->signedSum($balanceSheet->where('account_class', 'asset')->map(fn ($row) => $this->signedDifference((string) $row->debit_total, (string) $row->credit_total))->all());
        $liabilities = $this->signedSum($balanceSheet->where('account_class', 'liability')->map(fn ($row) => $this->signedDifference((string) $row->credit_total, (string) $row->debit_total))->all());
        $equity = $this->signedSum($balanceSheet->where('account_class', 'equity')->map(fn ($row) => $this->signedDifference((string) $row->credit_total, (string) $row->debit_total))->all());
        $equityIncludingCurrentEarnings = $this->signedAdd($equity, $cumulativeNetIncome);

        $trialDebit = $this->sum($trialBalance->pluck('debit_total')->all());
        $trialCredit = $this->sum($trialBalance->pluck('credit_total')->all());

        return [
            'from' => $from,
            'to' => $to,
            'trialBalance' => $trialBalance,
            'trialDebit' => $trialDebit,
            'trialCredit' => $trialCredit,
            'incomeRows' => $incomeRows,
            'revenue' => $revenue,
            'expenses' => $expenses,
            'netIncome' => $netIncome,
            'balanceSheet' => $balanceSheet,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'currentEarnings' => $cumulativeNetIncome,
            'periodNetIncome' => $netIncome,
            'equityIncludingCurrentEarnings' => $equityIncludingCurrentEarnings,
            'balanceSheetDifference' => $this->signedSubtract($assets, $this->signedAdd($liabilities, $equityIncludingCurrentEarnings)),
        ];
    }

    private function sum(array $values): string
    {
        $total = '0.000000000';
        foreach ($values as $value) {
            $total = DecimalAmount::add($total, $this->absolute((string) $value));
        }
        return $total;
    }


    private function signedSum(array $values): string
    {
        $total = '0.000000000';
        foreach ($values as $value) {
            $total = $this->signedAdd($total, (string) $value);
        }
        return $total;
    }

    private function positiveDifference(string $left, string $right): string
    {
        return DecimalAmount::compare($left, $right) >= 0
            ? DecimalAmount::subtract($left, $right)
            : '0.000000000';
    }

    private function signedDifference(string $left, string $right): string
    {
        if (DecimalAmount::compare($left, $right) >= 0) {
            return DecimalAmount::subtract($left, $right);
        }
        return '-'.DecimalAmount::subtract($right, $left);
    }


    private function signedAdd(string $left, string $right): string
    {
        $leftNegative = str_starts_with($left, '-');
        $rightNegative = str_starts_with($right, '-');
        $a = $this->absolute($left);
        $b = $this->absolute($right);
        if ($leftNegative === $rightNegative) {
            $sum = DecimalAmount::add($a, $b);
            return $leftNegative && DecimalAmount::compare($sum, '0') !== 0 ? '-'.$sum : $sum;
        }
        $comparison = DecimalAmount::compare($a, $b);
        if ($comparison === 0) return '0.000000000';
        if ($comparison > 0) {
            $difference = DecimalAmount::subtract($a, $b);
            return $leftNegative ? '-'.$difference : $difference;
        }
        $difference = DecimalAmount::subtract($b, $a);
        return $rightNegative ? '-'.$difference : $difference;
    }

    private function signedSubtract(string $left, string $right): string
    {
        $negated = str_starts_with($right, '-') ? substr($right, 1) : '-'.$right;
        return $this->signedAdd($left, $negated);
    }

    private function absolute(string $value): string
    {
        return str_starts_with($value, '-') ? substr($value, 1) : $value;
    }

    private function net(string $debit, string $credit): array
    {
        $comparison = DecimalAmount::compare($debit, $credit);
        if ($comparison === 0) return ['balanced', '0.000000000'];
        return $comparison > 0
            ? ['debit', DecimalAmount::subtract($debit, $credit)]
            : ['credit', DecimalAmount::subtract($credit, $debit)];
    }
}
