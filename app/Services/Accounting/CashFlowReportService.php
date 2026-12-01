<?php

declare(strict_types=1);

namespace App\\Services\\Accounting;

use App\\Support\\DecimalAmount;
use Illuminate\\Support\\Facades\\DB;
use InvalidArgumentException;

final class CashFlowReportService
{
    private const ROLES = ['cash', 'operating', 'investing', 'financing', 'excluded'];

    public function build(string $from, string $to): array
    {
        if ($from > $to) {
            throw new InvalidArgumentException('Report start date must not be after end date.');
        }

        $cashAccountIds = DB::table('accounting_cash_flow_mappings')
            ->where('cash_flow_role', 'cash')->pluck('account_id')->all();

        $opening = $this->cashBalance($cashAccountIds, '<', $from);
        $closing = $this->cashBalance($cashAccountIds, '<=', $to);
        $buckets = ['operating' => $this->zero(), 'investing' => $this->zero(), 'financing' => $this->zero(), 'unclassified' => $this->zero(), 'excluded' => $this->zero()];
        $rows = [];

        if ($cashAccountIds !== []) {
            $journals = DB::table('accounting_journals as journal')
                ->join('accounting_journal_lines as line', 'line.journal_id', '=', 'journal.id')
                ->join('accounting_accounts as account', 'account.id', '=', 'line.account_id')
                ->leftJoin('accounting_cash_flow_mappings as mapping', 'mapping.account_id', '=', 'account.id')
                ->where('journal.status', 'posted')
                ->whereDate('journal.accounting_date', '>=', $from)
                ->whereDate('journal.accounting_date', '<=', $to)
                ->orderBy('journal.accounting_date')->orderBy('journal.id')->orderBy('line.id')
                ->get([
                    'journal.id as journal_id', 'journal.journal_number', 'journal.accounting_date',
                    'journal.description as journal_description', 'line.account_id',
                    'line.base_debit', 'line.base_credit', 'mapping.cash_flow_role',
                ])->groupBy('journal_id');

            foreach ($journals as $lines) {
                $cashMovement = $this->zero();
                $counterpartRoles = [];
                foreach ($lines as $line) {
                    if ($line->cash_flow_role === 'cash') {
                        $cashMovement = $this->add($cashMovement, $this->difference((string) $line->base_debit, (string) $line->base_credit));
                    } else {
                        $counterpartRoles[] = $line->cash_flow_role;
                    }
                }
                if (DecimalAmount::compare($this->absolute($cashMovement), $this->zero()) === 0) {
                    continue;
                }

                $uniqueRoles = array_values(array_unique($counterpartRoles));
                if ($uniqueRoles === ['excluded'] || $uniqueRoles === []) {
                    $bucket = 'excluded';
                } elseif (count($uniqueRoles) === 1 && in_array($uniqueRoles[0], ['operating', 'investing', 'financing'], true)) {
                    $bucket = $uniqueRoles[0];
                } else {
                    $bucket = 'unclassified';
                }
                $buckets[$bucket] = $this->add($buckets[$bucket], $cashMovement);
                $first = $lines->first();
                $rows[] = [
                    'journal_id' => (int) $first->journal_id,
                    'journal_number' => $first->journal_number,
                    'accounting_date' => $first->accounting_date,
                    'description' => $first->journal_description,
                    'cash_movement' => $cashMovement,
                    'classification' => $bucket,
                ];
            }
        }

        $netChange = $this->difference($closing, $opening);
        $classifiedTotal = $this->zero();
        foreach ($buckets as $amount) {
            $classifiedTotal = $this->add($classifiedTotal, $amount);
        }

        return [
            'from' => $from, 'to' => $to, 'opening_cash' => $opening, 'closing_cash' => $closing,
            'net_change' => $netChange, 'buckets' => $buckets, 'reconciliation_difference' => $this->difference($netChange, $classifiedTotal),
            'rows' => $rows,
            'mappings' => DB::table('accounting_cash_flow_mappings as mapping')
                ->join('accounting_accounts as account', 'account.id', '=', 'mapping.account_id')
                ->orderBy('account.code')->get(['account.id', 'account.code', 'account.name', 'account.account_class', 'mapping.cash_flow_role']),
            'accounts' => DB::table('accounting_accounts')->where('is_active', true)->where('allows_posting', true)->orderBy('code')->get(['id', 'code', 'name', 'account_class']),
        ];
    }

    private function cashBalance(array $accountIds, string $operator, string $date): string
    {
        if ($accountIds === []) return $this->zero();
        $totals = DB::table('accounting_journal_lines as line')
            ->join('accounting_journals as journal', 'journal.id', '=', 'line.journal_id')
            ->where('journal.status', 'posted')->whereIn('line.account_id', $accountIds)
            ->whereDate('journal.accounting_date', $operator, $date)
            ->selectRaw('COALESCE(SUM(line.base_debit), 0) AS debit_total')
            ->selectRaw('COALESCE(SUM(line.base_credit), 0) AS credit_total')->first();
        return $this->difference((string) $totals->debit_total, (string) $totals->credit_total);
    }

    private function zero(): string { return '0.000000000'; }

    private function absolute(string $value): string { return str_starts_with($value, '-') ? substr($value, 1) : $value; }

    private function difference(string $left, string $right): string
    {
        $negative = str_starts_with($left, '-');
        $rightNegative = str_starts_with($right, '-');
        $a = $this->absolute($left); $b = $this->absolute($right);
        if ($negative !== $rightNegative) {
            $sum = DecimalAmount::add($a, $b);
            return $negative ? '-'.$sum : $sum;
        }
        $cmp = DecimalAmount::compare($a, $b);
        if ($cmp === 0) return $this->zero();
        $value = $cmp > 0 ? DecimalAmount::subtract($a, $b) : DecimalAmount::subtract($b, $a);
        return $cmp > 0 ? ($negative ? '-'.$value : $value) : ($negative ? $value : '-'.$value);
    }

    private function add(string $left, string $right): string { return $this->difference($left, $this->negate($right)); }
    private function negate(string $value): string { return str_starts_with($value, '-') ? substr($value, 1) : '-'.$value; }
}
