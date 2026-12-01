<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Services\Accounting\FinancialStatementReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialStatementReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_financial_statements_use_posted_entries_and_balance_sheet_includes_cumulative_earnings(): void
    {
        $year = AccountingFiscalYear::query()->create([
            'code' => 'FS-2026', 'name' => 'Financial statements test',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $period = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-01', 'name' => 'January',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-01-31', 'status' => 'open',
        ]);
        $cash = $this->account('FS-101', 'Cash', 'asset', 'debit');
        $liability = $this->account('FS-201', 'Payables', 'liability', 'credit');
        $equity = $this->account('FS-301', 'Capital', 'equity', 'credit');
        $revenue = $this->account('FS-401', 'Sales revenue', 'revenue', 'credit');
        $expense = $this->account('FS-501', 'Operating expense', 'expense', 'debit');

        $this->journal($period, 'FS-OPEN', '2026-01-02', [
            [$cash, '1000', '0'], [$liability, '0', '200'], [$equity, '0', '800'],
        ], true);
        $this->journal($period, 'FS-SALE', '2026-01-10', [
            [$cash, '500', '0'], [$revenue, '0', '500'],
        ], true);
        $this->journal($period, 'FS-EXPENSE', '2026-01-15', [
            [$expense, '200', '0'], [$cash, '0', '200'],
        ], true);
        $this->journal($period, 'FS-DRAFT', '2026-01-20', [
            [$cash, '900', '0'], [$revenue, '0', '900'],
        ], false);

        $report = app(FinancialStatementReportService::class)->build('2026-01-01', '2026-01-31');

        $this->assertSame('500.000000000', $report['revenue']);
        $this->assertSame('200.000000000', $report['expenses']);
        $this->assertSame('300.000000000', $report['periodNetIncome']);
        $this->assertSame('1300.000000000', $report['assets']);
        $this->assertSame('200.000000000', $report['liabilities']);
        $this->assertSame('800.000000000', $report['equity']);
        $this->assertSame('300.000000000', $report['currentEarnings']);
        $this->assertSame('0.000000000', $report['balanceSheetDifference']);
        $this->assertSame($report['trialDebit'], $report['trialCredit']);
    }

    private function account(string $code, string $name, string $class, string $normal): AccountingAccount
    {
        return AccountingAccount::query()->create([
            'code' => $code, 'name' => $name, 'account_class' => $class,
            'normal_balance' => $normal, 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);
    }

    private function journal(AccountingPeriod $period, string $number, string $date, array $lines, bool $posted): void
    {
        $journal = AccountingJournal::query()->create([
            'fiscal_year_id' => $period->fiscal_year_id, 'period_id' => $period->id,
            'journal_number' => $number, 'document_date' => $date,
            'accounting_date' => $date, 'description' => $number, 'status' => 'draft',
        ]);
        foreach ($lines as [$account, $debit, $credit]) {
            $journal->lines()->create([
                'account_id' => $account->id, 'currency_code' => 'USD',
                'debit' => $debit, 'credit' => $credit,
                'base_debit' => $debit, 'base_credit' => $credit, 'exchange_rate' => '1',
            ]);
        }
        if ($posted) {
            $journal->forceFill(['status' => 'posted'])->save();
        }
    }
}
