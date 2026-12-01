<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\AccountingJournal;
use App\Models\User;
use App\Services\Accounting\FiscalPeriodClosingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class FiscalPeriodClosingTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $year = AccountingFiscalYear::query()->create([
            'code' => 'FY-CLOSE', 'name' => 'Closing year',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-02-28', 'status' => 'open',
        ]);
        $jan = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-01', 'name' => 'January',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-01-31', 'status' => 'open',
        ]);
        $feb = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-02', 'name' => 'February',
            'starts_on' => '2026-02-01', 'ends_on' => '2026-02-28', 'status' => 'open',
        ]);
        $actor = User::query()->create([
            'name' => 'Finance Admin', 'email' => 'finance-close@example.test', 'password' => 'secret-password',
        ]);

        return [$year, $jan, $feb, $actor];
    }

    public function test_period_cannot_close_while_draft_journals_exist(): void
    {
        [, $jan, , $actor] = $this->fixture();
        AccountingJournal::query()->create([
            'fiscal_year_id' => $jan->fiscal_year_id, 'period_id' => $jan->id,
            'journal_number' => 'DRAFT-1', 'document_date' => '2026-01-10',
            'accounting_date' => '2026-01-10', 'description' => 'Unposted journal', 'status' => 'draft',
        ]);

        try {
            app(FiscalPeriodClosingService::class)->closePeriod($jan, $actor->id);
            $this->fail('A period with draft journals must not close.');
        } catch (ValidationException) {
            $this->assertSame('open', $jan->fresh()->status);
        }
    }

    public function test_period_closure_records_actor_and_timestamp(): void
    {
        [, $jan, , $actor] = $this->fixture();
        $closed = app(FiscalPeriodClosingService::class)->closePeriod($jan, $actor->id);

        $this->assertSame('closed', $closed->status);
        $this->assertSame($actor->id, $closed->closed_by);
        $this->assertNotNull($closed->closed_at);
    }

    public function test_fiscal_year_requires_all_periods_closed(): void
    {
        [$year, $jan, , $actor] = $this->fixture();
        app(FiscalPeriodClosingService::class)->closePeriod($jan, $actor->id);

        try {
            app(FiscalPeriodClosingService::class)->closeFiscalYear($year, $actor->id);
            $this->fail('A fiscal year with an open period must not close.');
        } catch (ValidationException) {
            $this->assertSame('open', $year->fresh()->status);
        }
    }

    public function test_fiscal_year_closes_only_after_all_periods_close(): void
    {
        [$year, $jan, $feb, $actor] = $this->fixture();
        $service = app(FiscalPeriodClosingService::class);
        $service->closePeriod($jan, $actor->id);
        $service->closePeriod($feb, $actor->id);

        $closed = $service->closeFiscalYear($year, $actor->id);
        $this->assertSame('closed', $closed->status);
        $this->assertSame($actor->id, $closed->closed_by);
        $this->assertNotNull($closed->closed_at);
    }

    public function test_closed_period_cannot_be_closed_twice(): void
    {
        [, $jan, , $actor] = $this->fixture();
        $service = app(FiscalPeriodClosingService::class);
        $service->closePeriod($jan, $actor->id);

        $this->expectException(RuntimeException::class);
        $service->closePeriod($jan, $actor->id);
    }
}
