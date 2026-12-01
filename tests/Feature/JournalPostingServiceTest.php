<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\User;
use App\Services\Accounting\JournalPostingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class JournalPostingServiceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $year = AccountingFiscalYear::query()->create([
            'code' => 'FY26', 'name' => 'Fiscal 2026',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $period = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-12', 'name' => 'December',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $debit = AccountingAccount::query()->create([
            'code' => '101', 'name' => 'Cash', 'account_class' => 'asset',
            'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);
        $credit = AccountingAccount::query()->create([
            'code' => '301', 'name' => 'Capital', 'account_class' => 'equity',
            'normal_balance' => 'credit', 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);

        $actor = User::query()->create(['name' => 'Accounting Admin', 'email' => 'accounting@example.test', 'password' => 'secret-password']);

        return [$year, $period, $debit, $credit, $actor];
    }

    private function header(AccountingPeriod $period): array
    {
        return [
            'period_id' => $period->id, 'journal_number' => 'JV-0001',
            'document_date' => '2026-12-01', 'accounting_date' => '2026-12-01',
            'description' => 'Opening cash entry', 'created_by' => null,
        ];
    }

    public function test_balanced_draft_can_be_posted_once(): void
    {
        [, $period, $debit, $credit, $actor] = $this->fixture();
        $service = app(JournalPostingService::class);
        $journal = $service->createDraft($this->header($period), [
            ['account_id' => $debit->id, 'currency_code' => 'USD', 'debit' => '100', 'credit' => '0', 'base_debit' => '100', 'base_credit' => '0', 'exchange_rate' => '1'],
            ['account_id' => $credit->id, 'currency_code' => 'USD', 'debit' => '0', 'credit' => '100', 'base_debit' => '0', 'base_credit' => '100', 'exchange_rate' => '1'],
        ]);

        $posted = $service->post($journal, $actor->id);
        $this->assertSame('posted', $posted->status);
        $this->assertNotNull($posted->posted_at);

        $this->expectException(RuntimeException::class);
        $service->post($posted, $actor->id);
    }

    public function test_unbalanced_base_currency_journal_cannot_be_posted(): void
    {
        [, $period, $debit, $credit, $actor] = $this->fixture();
        $service = app(JournalPostingService::class);
        $journal = $service->createDraft($this->header($period), [
            ['account_id' => $debit->id, 'currency_code' => 'USD', 'debit' => '100', 'credit' => '0', 'base_debit' => '100', 'base_credit' => '0', 'exchange_rate' => '1'],
            ['account_id' => $credit->id, 'currency_code' => 'USD', 'debit' => '0', 'credit' => '100', 'base_debit' => '0', 'base_credit' => '99', 'exchange_rate' => '1'],
        ]);

        $this->expectException(RuntimeException::class);
        $service->post($journal, $actor->id);
    }


    public function test_posted_journal_and_lines_cannot_be_modified_or_extended(): void
    {
        [, $period, $debit, $credit, $actor] = $this->fixture();
        $service = app(JournalPostingService::class);
        $journal = $service->createDraft($this->header($period), [
            ['account_id' => $debit->id, 'currency_code' => 'USD', 'debit' => '100', 'credit' => '0', 'base_debit' => '100', 'base_credit' => '0', 'exchange_rate' => '1'],
            ['account_id' => $credit->id, 'currency_code' => 'USD', 'debit' => '0', 'credit' => '100', 'base_debit' => '0', 'base_credit' => '100', 'exchange_rate' => '1'],
        ]);
        $posted = $service->post($journal, $actor->id);

        try {
            $posted->update(['description' => 'Tampered']);
            $this->fail('Posted journal update should be rejected.');
        } catch (RuntimeException) {
            $this->assertSame('Opening cash entry', $posted->fresh()->description);
        }

        try {
            $posted->lines->first()->update(['description' => 'Tampered']);
            $this->fail('Posted journal line update should be rejected.');
        } catch (RuntimeException) {
            $this->assertNotSame('Tampered', $posted->lines->first()->fresh()->description);
        }

        $this->expectException(RuntimeException::class);
        $posted->lines()->create([
            'account_id' => $debit->id, 'currency_code' => 'USD',
            'debit' => '1', 'credit' => '0', 'base_debit' => '1', 'base_credit' => '0', 'exchange_rate' => '1',
        ]);
    }


    public function test_journal_lines_can_be_tagged_to_a_customer_for_subsidiary_reporting(): void
    {
        [, $period, $debit, $credit, $customer] = $this->fixture();
        $journal = app(JournalPostingService::class)->createDraft($this->header($period), [
            ['account_id' => $debit->id, 'currency_code' => 'USD', 'debit' => '25', 'credit' => '0', 'base_debit' => '25', 'base_credit' => '0', 'exchange_rate' => '1', 'party_type' => 'customer', 'party_id' => $customer->id],
            ['account_id' => $credit->id, 'currency_code' => 'USD', 'debit' => '0', 'credit' => '25', 'base_debit' => '0', 'base_credit' => '25', 'exchange_rate' => '1'],
        ]);

        $this->assertSame('customer', $journal->lines->first()->party_type);
        $this->assertSame($customer->id, $journal->lines->first()->party_id);
    }

    public function test_closed_period_rejects_new_draft(): void
    {
        [, $period, $debit, $credit] = $this->fixture();
        $period->update(['status' => 'closed']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(JournalPostingService::class)->createDraft($this->header($period), [
            ['account_id' => $debit->id, 'currency_code' => 'USD', 'debit' => '10', 'credit' => '0', 'base_debit' => '10', 'base_credit' => '0', 'exchange_rate' => '1'],
            ['account_id' => $credit->id, 'currency_code' => 'USD', 'debit' => '0', 'credit' => '10', 'base_debit' => '0', 'base_credit' => '10', 'exchange_rate' => '1'],
        ]);
    }
}
