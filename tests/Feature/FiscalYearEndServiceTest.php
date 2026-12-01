<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\User;
use App\Services\Accounting\FiscalYearEndService;
use App\Services\Accounting\JournalPostingService;
use App\Support\DecimalAmount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FiscalYearEndServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_end_closing_posts_profit_to_retained_earnings_and_opening_carries_forward_balance_sheet(): void
    {
        $user = User::query()->create([
            'name' => 'Year End Admin', 'email' => 'year-end@example.test',
            'password' => 'secret-password',
        ]);
        $year = AccountingFiscalYear::query()->create([
            'code' => 'FY-END-2026', 'name' => 'Year ending 2026', 'base_currency_code' => 'USD',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $closedPeriod = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-H1', 'name' => 'First half',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-06-30', 'status' => 'closed',
            'closed_at' => now(), 'closed_by' => $user->id,
        ]);
        $finalPeriod = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-H2', 'name' => 'Second half',
            'starts_on' => '2026-07-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);

        $cash = $this->account('YE-101', 'Cash', 'asset', 'debit');
        $payables = $this->account('YE-201', 'Payables', 'liability', 'credit');
        $capital = $this->account('YE-301', 'Capital', 'equity', 'credit');
        $retained = $this->account('YE-302', 'Retained earnings', 'equity', 'credit');
        $revenue = $this->account('YE-401', 'Sales', 'revenue', 'credit');
        $expense = $this->account('YE-501', 'Operating expense', 'expense', 'debit');

        $posting = app(JournalPostingService::class);
        $opening = $posting->createDraft([
            'period_id' => $finalPeriod->id, 'journal_number' => 'YE-BASE-1',
            'document_date' => '2026-07-02', 'accounting_date' => '2026-07-02',
            'description' => 'Initial balances', 'created_by' => $user->id,
        ], [
            $this->line($cash, '1000', '0'), $this->line($payables, '0', '200'),
            $this->line($capital, '0', '800'),
        ]);
        $posting->post($opening, $user->id);

        $activity = $posting->createDraft([
            'period_id' => $finalPeriod->id, 'journal_number' => 'YE-ACT-1',
            'document_date' => '2026-08-02', 'accounting_date' => '2026-08-02',
            'description' => 'Revenue and expense', 'created_by' => $user->id,
        ], [
            $this->line($cash, '500', '0'), $this->line($revenue, '0', '500'),
            $this->line($expense, '200', '0'), $this->line($cash, '0', '200'),
        ]);
        $posting->post($activity, $user->id);

        $closingJournal = app(FiscalYearEndService::class)->close($year, $retained->id, $user->id);

        $this->assertNotNull($closingJournal);
        $this->assertSame('posted', $closingJournal->status);
        $this->assertSame('closed', $finalPeriod->fresh()->status);
        $this->assertSame('closed', $year->fresh()->status);
        $this->assertSame('fiscal_year_closing', $closingJournal->source_type);

        $nextYear = AccountingFiscalYear::query()->create([
            'code' => 'FY-OPEN-2027', 'name' => 'Year 2027', 'base_currency_code' => 'USD',
            'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'status' => 'open',
        ]);
        AccountingPeriod::query()->create([
            'fiscal_year_id' => $nextYear->id, 'code' => '2027-01', 'name' => 'January',
            'starts_on' => '2027-01-01', 'ends_on' => '2027-01-31', 'status' => 'open',
        ]);

        $openingJournal = app(FiscalYearEndService::class)->createOpeningBalances($nextYear, $year->fresh(), $user->id);

        $this->assertSame('posted', $openingJournal->status);
        $this->assertSame('fiscal_year_opening', $openingJournal->source_type);
        $this->assertSame(4, $openingJournal->lines()->count());
        $this->assertSame(0, DecimalAmount::compare((string) $openingJournal->lines()->sum('base_debit'), '1300'));
        $this->assertSame(0, DecimalAmount::compare((string) $openingJournal->lines()->sum('base_credit'), '1300'));
    }

    private function account(string $code, string $name, string $class, string $normal): AccountingAccount
    {
        return AccountingAccount::query()->create([
            'code' => $code, 'name' => $name, 'account_class' => $class,
            'normal_balance' => $normal, 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);
    }

    private function line(AccountingAccount $account, string $debit, string $credit): array
    {
        return [
            'account_id' => $account->id, 'currency_code' => 'USD',
            'debit' => $debit, 'credit' => $credit,
            'base_debit' => $debit, 'base_credit' => $credit, 'exchange_rate' => '1',
        ];
    }
}
