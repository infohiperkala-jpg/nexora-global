<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingBankAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingJournal;
use App\Models\AccountingJournalLine;
use App\Models\AccountingPeriod;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\User;
use App\Services\Accounting\BankReconciliationService;
use App\Services\Accounting\BankReconciliationAnalysisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::query()->create([
            'name' => 'Treasury Admin',
            'email' => 'treasury@example.test',
            'password' => 'secret-password',
        ]);
        $year = AccountingFiscalYear::query()->create([
            'code' => 'BANK-FY26', 'name' => 'Bank test year',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $period = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-12', 'name' => 'December',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $bankLedger = AccountingAccount::query()->create([
            'code' => 'BANK-101', 'name' => 'Operating bank', 'account_class' => 'asset',
            'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);
        $offset = AccountingAccount::query()->create([
            'code' => 'BANK-301', 'name' => 'Clearing', 'account_class' => 'liability',
            'normal_balance' => 'credit', 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);
        $bank = AccountingBankAccount::query()->create([
            'accounting_account_id' => $bankLedger->id, 'bank_name' => 'Test Bank',
            'account_name' => 'Operating account', 'currency_code' => 'USD', 'created_by' => $user->id,
        ]);
        $reconciliation = BankReconciliation::query()->create([
            'bank_account_id' => $bank->id, 'statement_date' => '2026-12-15',
            'statement_ending_balance' => '125.000000000', 'currency_code' => 'USD',
            'status' => 'draft', 'created_by' => $user->id,
        ]);
        $journal = AccountingJournal::query()->create([
            'fiscal_year_id' => $year->id, 'period_id' => $period->id,
            'journal_number' => 'BANK-JV-1', 'document_date' => '2026-12-15',
            'accounting_date' => '2026-12-15', 'description' => 'Bank deposit', 'status' => 'draft',
        ]);
        $journalLine = AccountingJournalLine::query()->create([
            'journal_id' => $journal->id, 'account_id' => $bankLedger->id,
            'currency_code' => 'USD', 'debit' => '125', 'credit' => '0',
            'base_debit' => '125', 'base_credit' => '0', 'exchange_rate' => '1',
        ]);
        $journal->forceFill(['status' => 'posted'])->save();
        $statementLine = BankStatementLine::query()->create([
            'bank_reconciliation_id' => $reconciliation->id, 'transaction_date' => '2026-12-15',
            'bank_reference' => 'BANK-REF-1', 'description' => 'Customer deposit',
            'signed_amount' => '125',
        ]);

        return [$user, $reconciliation, $statementLine, $journalLine];
    }

    public function test_statement_line_matches_only_same_posted_bank_ledger_line_and_amount(): void
    {
        [$user, , $statementLine, $journalLine] = $this->fixture();

        $matched = app(BankReconciliationService::class)->match($statementLine, $journalLine, $user->id);

        $this->assertSame($journalLine->id, $matched->matched_journal_line_id);
        $this->assertSame($user->id, $matched->matched_by);
        $this->assertNotNull($matched->matched_at);
    }

    public function test_reconciliation_cannot_complete_while_statement_lines_are_unmatched(): void
    {
        [$user, $reconciliation] = $this->fixture();

        try {
            app(BankReconciliationService::class)->complete($reconciliation, $user->id);
            $this->fail('An unmatched statement line must block completion.');
        } catch (ValidationException) {
            $this->assertSame('draft', $reconciliation->fresh()->status);
        }
    }

    public function test_reconciliation_completes_after_every_statement_line_is_matched(): void
    {
        [$user, $reconciliation, $statementLine, $journalLine] = $this->fixture();
        $service = app(BankReconciliationService::class);
        $service->match($statementLine, $journalLine, $user->id);

        $completed = $service->complete($reconciliation, $user->id);

        $this->assertSame('completed', $completed->status);
        $this->assertSame($user->id, $completed->completed_by);
        $this->assertNotNull($completed->completed_at);
    }

    public function test_statement_line_cannot_match_a_different_amount(): void
    {
        [$user, , $statementLine, $journalLine] = $this->fixture();
        $statementLine->update(['signed_amount' => '126.000000000']);

        $this->expectException(ValidationException::class);
        app(BankReconciliationService::class)->match($statementLine, $journalLine, $user->id);
    }

    public function test_unique_exact_match_is_suggested_without_automatically_matching(): void
    {
        [, $reconciliation, $statementLine, $journalLine] = $this->fixture();
        $analysis = app(BankReconciliationAnalysisService::class)->analyze($reconciliation->fresh(['bankAccount', 'lines']));
        $this->assertSame('unique', $analysis['suggestions'][$statementLine->id]['status']);
        $this->assertSame($journalLine->id, $analysis['suggestions'][$statementLine->id]['journal_line_id']);
        $this->assertNull($statementLine->fresh()->matched_journal_line_id);
        $this->assertTrue($analysis['balance_matches']);
        $this->assertSame('0.000000000', $analysis['difference']);
    }

    public function test_completion_is_blocked_when_statement_and_ledger_ending_balances_differ(): void
    {
        [$user, $reconciliation, $statementLine, $journalLine] = $this->fixture();
        $reconciliation->update(['statement_ending_balance' => '126.000000000']);
        $service = app(BankReconciliationService::class);
        $service->match($statementLine, $journalLine, $user->id);
        try {
            $service->complete($reconciliation, $user->id);
            $this->fail('A balance difference must block completion.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('does not equal the posted ledger balance', $exception->getMessage());
            $this->assertSame('draft', $reconciliation->fresh()->status);
        }
    }

    public function test_analysis_reports_ambiguous_exact_candidates_without_choosing_one(): void
    {
        [, $reconciliation, $statementLine, $journalLine] = $this->fixture();
        $journal = $journalLine->journal()->first();
        $duplicateJournal = AccountingJournal::query()->create([
            'fiscal_year_id' => $journal->fiscal_year_id, 'period_id' => $journal->period_id,
            'journal_number' => 'BANK-JV-2', 'document_date' => '2026-12-15',
            'accounting_date' => '2026-12-15', 'description' => 'Second bank deposit', 'status' => 'draft',
        ]);
        AccountingJournalLine::query()->create([
            'journal_id' => $duplicateJournal->id, 'account_id' => $journalLine->account_id,
            'currency_code' => 'USD', 'debit' => '125', 'credit' => '0',
            'base_debit' => '125', 'base_credit' => '0', 'exchange_rate' => '1',
        ]);
        $duplicateJournal->forceFill(['status' => 'posted'])->save();
        $analysis = app(BankReconciliationAnalysisService::class)->analyze($reconciliation->fresh(['bankAccount', 'lines']));
        $this->assertSame('ambiguous', $analysis['suggestions'][$statementLine->id]['status']);
        $this->assertNull($analysis['suggestions'][$statementLine->id]['journal_line_id']);
        $this->assertSame(2, $analysis['suggestions'][$statementLine->id]['candidate_count']);
    }

}
