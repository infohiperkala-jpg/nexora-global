<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Services\Accounting\GeneralLedgerReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeneralLedgerReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_calculates_opening_period_and_running_balances_from_posted_lines_only(): void
    {
        $year = AccountingFiscalYear::query()->create([
            'code' => 'FY26', 'name' => 'Fiscal 2026',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $period = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-12', 'name' => 'December',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $cash = AccountingAccount::query()->create([
            'code' => '101', 'name' => 'Cash', 'account_class' => 'asset',
            'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);
        $offset = AccountingAccount::query()->create([
            'code' => '301', 'name' => 'Capital', 'account_class' => 'equity',
            'normal_balance' => 'credit', 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);

        $this->journal($period, $cash, $offset, 'JV-OPEN', '2026-12-05', '100', '0', 'posted');
        $this->journal($period, $cash, $offset, 'JV-CREDIT', '2026-12-12', '0', '30', 'posted');
        $this->journal($period, $cash, $offset, 'JV-DEBIT', '2026-12-13', '10', '0', 'posted');
        $this->journal($period, $cash, $offset, 'JV-DRAFT', '2026-12-14', '999', '0', 'draft');

        $report = app(GeneralLedgerReportService::class)->forAccount($cash->id, '2026-12-10', '2026-12-31');

        $this->assertSame('100.000000000', $report['opening_balance']);
        $this->assertSame('debit', $report['opening_side']);
        $this->assertSame('10.000000000', $report['period_debit']);
        $this->assertSame('30.000000000', $report['period_credit']);
        $this->assertSame('80.000000000', $report['closing_balance']);
        $this->assertSame('debit', $report['closing_side']);
        $this->assertCount(2, $report['rows']);
        $this->assertSame('70.000000000', $report['rows'][0]->running_balance);
        $this->assertSame('80.000000000', $report['rows'][1]->running_balance);
    }

    private function journal(AccountingPeriod $period, AccountingAccount $account, AccountingAccount $offset, string $number, string $date, string $debit, string $credit, string $status): void
    {
        $journal = AccountingJournal::query()->create([
            'fiscal_year_id' => $period->fiscal_year_id,
            'period_id' => $period->id,
            'journal_number' => $number,
            'document_date' => $date,
            'accounting_date' => $date,
            'description' => $number,
            'status' => 'draft',
        ]);
        $journal->lines()->create([
            'account_id' => $account->id, 'currency_code' => 'USD',
            'debit' => $debit, 'credit' => $credit,
            'base_debit' => $debit, 'base_credit' => $credit, 'exchange_rate' => '1',
        ]);
        $journal->lines()->create([
            'account_id' => $offset->id, 'currency_code' => 'USD',
            'debit' => $credit, 'credit' => $debit,
            'base_debit' => $credit, 'base_credit' => $debit, 'exchange_rate' => '1',
        ]);
        if ($status === 'posted') {
            $journal->forceFill(['status' => 'posted'])->save();
        }
    }
}
