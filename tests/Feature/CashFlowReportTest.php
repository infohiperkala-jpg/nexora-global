<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\User;
use App\Services\Accounting\CashFlowReportService;
use App\Services\Accounting\JournalPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CashFlowReportTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $year = AccountingFiscalYear::query()->create([
            'code' => 'CF26', 'name' => 'Cash Flow 2026',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $period = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-06', 'name' => 'June 2026',
            'starts_on' => '2026-06-01', 'ends_on' => '2026-06-30', 'status' => 'open',
        ]);
        $cash = AccountingAccount::query()->create([
            'code' => '1010', 'name' => 'Cash at bank', 'account_class' => 'asset',
            'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true, 'is_active' => true,
        ]);
        $revenue = AccountingAccount::query()->create([
            'code' => '4010', 'name' => 'Sales revenue', 'account_class' => 'revenue',
            'normal_balance' => 'credit', 'level' => 1, 'allows_posting' => true, 'is_active' => true,
        ]);
        $capital = AccountingAccount::query()->create([
            'code' => '3010', 'name' => 'Owner capital', 'account_class' => 'equity',
            'normal_balance' => 'credit', 'level' => 1, 'allows_posting' => true, 'is_active' => true,
        ]);
        $actor = User::query()->create(['name' => 'Cash Flow Admin', 'email' => 'cashflow@example.test', 'password' => 'secret-password']);

        return [$period, $cash, $revenue, $capital, $actor];
    }

    private function postJournal(AccountingPeriod $period, User $actor, array $lines, string $number): void
    {
        $journal = app(JournalPostingService::class)->createDraft([
            'period_id' => $period->id, 'journal_number' => $number,
            'document_date' => '2026-06-15', 'accounting_date' => '2026-06-15',
            'description' => 'Cash flow test journal', 'created_by' => $actor->id,
        ], $lines);
        app(JournalPostingService::class)->post($journal, $actor->id);
    }

    public function test_cash_flow_classifies_mapped_operating_movement_and_reconciles(): void
    {
        [$period, $cash, $revenue, , $actor] = $this->fixture();
        DB::table('accounting_cash_flow_mappings')->insert([
            ['account_id' => $cash->id, 'cash_flow_role' => 'cash', 'created_at' => now(), 'updated_at' => now()],
            ['account_id' => $revenue->id, 'cash_flow_role' => 'operating', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->postJournal($period, $actor, [
            ['account_id' => $cash->id, 'currency_code' => 'USD', 'debit' => '125', 'credit' => '0', 'base_debit' => '125', 'base_credit' => '0', 'exchange_rate' => '1'],
            ['account_id' => $revenue->id, 'currency_code' => 'USD', 'debit' => '0', 'credit' => '125', 'base_debit' => '0', 'base_credit' => '125', 'exchange_rate' => '1'],
        ], 'CF-JV-1');

        $report = app(CashFlowReportService::class)->build('2026-06-01', '2026-06-30');
        $this->assertSame('125.000000000', $report['buckets']['operating']);
        $this->assertSame('125.000000000', $report['closing_cash']);
        $this->assertSame('0.000000000', $report['reconciliation_difference']);
        $this->assertCount(1, $report['rows']);
    }

    public function test_mixed_counterpart_categories_are_not_guessed(): void
    {
        [$period, $cash, $revenue, $capital, $actor] = $this->fixture();
        DB::table('accounting_cash_flow_mappings')->insert([
            ['account_id' => $cash->id, 'cash_flow_role' => 'cash', 'created_at' => now(), 'updated_at' => now()],
            ['account_id' => $revenue->id, 'cash_flow_role' => 'operating', 'created_at' => now(), 'updated_at' => now()],
            ['account_id' => $capital->id, 'cash_flow_role' => 'financing', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->postJournal($period, $actor, [
            ['account_id' => $cash->id, 'currency_code' => 'USD', 'debit' => '100', 'credit' => '0', 'base_debit' => '100', 'base_credit' => '0', 'exchange_rate' => '1'],
            ['account_id' => $revenue->id, 'currency_code' => 'USD', 'debit' => '0', 'credit' => '60', 'base_debit' => '0', 'base_credit' => '60', 'exchange_rate' => '1'],
            ['account_id' => $capital->id, 'currency_code' => 'USD', 'debit' => '0', 'credit' => '40', 'base_debit' => '0', 'base_credit' => '40', 'exchange_rate' => '1'],
        ], 'CF-JV-2');

        $report = app(CashFlowReportService::class)->build('2026-06-01', '2026-06-30');
        $this->assertSame('100.000000000', $report['buckets']['unclassified']);
        $this->assertSame('0.000000000', $report['buckets']['operating']);
        $this->assertSame('0.000000000', $report['reconciliation_difference']);
    }
}
