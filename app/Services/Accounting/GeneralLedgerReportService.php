<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AccountingAccount;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;

final class GeneralLedgerReportService
{
    public function forAccount(int $accountId, ?string $from, ?string $to, ?string $partyType = null, ?int $partyId = null): array
    {
        $account = AccountingAccount::query()->findOrFail($accountId);
        $base = DB::table('accounting_journal_lines as line')
            ->join('accounting_journals as journal', 'journal.id', '=', 'line.journal_id')
            ->where('journal.status', 'posted')
            ->where('line.account_id', $accountId)
            ->when($partyType !== null && $partyId !== null, fn ($query) => $query->where('line.party_type', $partyType)->where('line.party_id', $partyId));

        $openingRows = $from
            ? (clone $base)->whereDate('journal.accounting_date', '<', $from)->select('line.base_debit', 'line.base_credit')->get()
            : collect();

        $openingDebit = '0.000000000';
        $openingCredit = '0.000000000';
        foreach ($openingRows as $row) {
            $openingDebit = DecimalAmount::add($openingDebit, (string) $row->base_debit);
            $openingCredit = DecimalAmount::add($openingCredit, (string) $row->base_credit);
        }

        $query = (clone $base)
            ->when($from, fn ($builder) => $builder->whereDate('journal.accounting_date', '>=', $from))
            ->when($to, fn ($builder) => $builder->whereDate('journal.accounting_date', '<=', $to))
            ->orderBy('journal.accounting_date')
            ->orderBy('journal.id')
            ->orderBy('line.id')
            ->select([
                'line.id as line_id', 'line.currency_code', 'line.debit', 'line.credit',
                'line.base_debit', 'line.base_credit', 'line.exchange_rate', 'line.description as line_description',
                'journal.id as journal_id', 'journal.journal_number', 'journal.document_date',
                'journal.accounting_date', 'journal.description as journal_description',
            ]);

        $rows = $query->get();
        $runningDebit = $openingDebit;
        $runningCredit = $openingCredit;
        $periodDebit = '0.000000000';
        $periodCredit = '0.000000000';

        $rows = $rows->map(function ($row) use (&$runningDebit, &$runningCredit, &$periodDebit, &$periodCredit): object {
            $runningDebit = DecimalAmount::add($runningDebit, (string) $row->base_debit);
            $runningCredit = DecimalAmount::add($runningCredit, (string) $row->base_credit);
            $periodDebit = DecimalAmount::add($periodDebit, (string) $row->base_debit);
            $periodCredit = DecimalAmount::add($periodCredit, (string) $row->base_credit);
            [$side, $amount] = $this->balance($runningDebit, $runningCredit);
            $row->running_balance_side = $side;
            $row->running_balance = $amount;

            return $row;
        });

        [$openingSide, $openingBalance] = $this->balance($openingDebit, $openingCredit);
        [$closingSide, $closingBalance] = $this->balance($runningDebit, $runningCredit);

        return [
            'account' => $account,
            'rows' => $rows,
            'opening_debit' => $openingDebit,
            'opening_credit' => $openingCredit,
            'opening_side' => $openingSide,
            'opening_balance' => $openingBalance,
            'period_debit' => $periodDebit,
            'period_credit' => $periodCredit,
            'closing_side' => $closingSide,
            'closing_balance' => $closingBalance,
            'from' => $from,
            'to' => $to,
        ];
    }

    private function balance(string $debit, string $credit): array
    {
        $comparison = DecimalAmount::compare($debit, $credit);
        if ($comparison === 0) {
            return ['balanced', '0.000000000'];
        }

        return $comparison > 0
            ? ['debit', $this->subtract($debit, $credit)]
            : ['credit', $this->subtract($credit, $debit)];
    }

    private function subtract(string $left, string $right): string
    {
        $scale = 9;
        $a = str_replace('.', '', DecimalAmount::normalize($left, $scale));
        $b = str_replace('.', '', DecimalAmount::normalize($right, $scale));
        $b = str_pad($b, strlen($a), '0', STR_PAD_LEFT);
        $borrow = 0;
        $result = '';
        for ($i = strlen($a) - 1; $i >= 0; $i--) {
            $digit = (int) $a[$i] - $borrow - (int) ($b[$i] ?? '0');
            $borrow = $digit < 0 ? 1 : 0;
            if ($digit < 0) {
                $digit += 10;
            }
            $result = (string) $digit.$result;
        }
        $result = str_pad(ltrim($result, '0') ?: '0', $scale + 1, '0', STR_PAD_LEFT);

        return substr($result, 0, -$scale).'.'.substr($result, -$scale);
    }
}
