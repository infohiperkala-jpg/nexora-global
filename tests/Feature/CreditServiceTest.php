<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\AccountingJournal;
use App\Models\CreditApplication;
use App\Models\CreditProduct;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\Accounting\JournalPostingService;
use App\Services\Credit\CreditService;
use App\Support\DecimalAmount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class CreditServiceTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $year = AccountingFiscalYear::query()->create([
            'code' => 'FY-CREDIT', 'name' => 'Credit fiscal year',
            'starts_on' => '2020-01-01', 'ends_on' => '2035-12-31', 'status' => 'open',
        ]);
        $period = AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => 'CREDIT-OPEN', 'name' => 'Open credit period',
            'starts_on' => '2020-01-01', 'ends_on' => '2035-12-31', 'status' => 'open',
        ]);
        $receivable = AccountingAccount::query()->create(['code' => 'CR-AR', 'name' => 'Credit receivable', 'account_class' => 'asset', 'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true, 'is_active' => true]);
        $cash = AccountingAccount::query()->create(['code' => 'CR-CASH', 'name' => 'Credit bank', 'account_class' => 'asset', 'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true, 'is_active' => true]);
        $income = AccountingAccount::query()->create(['code' => 'CR-INT', 'name' => 'Credit interest income', 'account_class' => 'revenue', 'normal_balance' => 'credit', 'level' => 1, 'allows_posting' => true, 'is_active' => true]);
        $customer = User::query()->create(['name' => 'Credit Customer', 'email' => 'credit-customer@example.test', 'password' => 'password']);
        $admin = User::query()->create(['name' => 'Credit Admin', 'email' => 'credit-admin@example.test', 'password' => 'password']);
        $product = CreditProduct::query()->create([
            'code' => 'CREDIT-TEST', 'name' => 'Test flat-rate credit', 'currency_code' => 'USD',
            'minimum_principal' => '100', 'maximum_principal' => '5000',
            'monthly_interest_bps' => 100, 'maximum_term_months' => 12,
            'loan_receivable_account_id' => $receivable->id, 'cash_account_id' => $cash->id,
            'interest_income_account_id' => $income->id, 'is_active' => true,
        ]);
        $application = CreditApplication::query()->create([
            'application_number' => 'NX-CA-CREDITTEST', 'user_id' => $customer->id,
            'credit_product_id' => $product->id, 'requested_principal' => '1000',
            'requested_term_months' => 3, 'purpose' => 'Working capital for small business', 'status' => 'submitted',
        ]);
        return compact('period','receivable','cash','income','customer','admin','product','application');
    }

    public function test_approval_creates_exact_flat_rate_installment_schedule_without_disbursing_funds(): void
    {
        $f = $this->fixture();
        $contract = app(CreditService::class)->approve($f['application'], $f['admin']->id, now()->addMonth()->toDateString());
        $this->assertSame('approved_pending_disbursement', $contract->status);
        $this->assertSame('30.000000000', $contract->total_interest);
        $this->assertSame('1030.000000000', $contract->total_due);
        $this->assertCount(3, $contract->installments);
        $principal = '0.000000000';
        $interest = '0.000000000';
        foreach ($contract->installments as $line) {
            $principal = DecimalAmount::add($principal, (string) $line->principal_due);
            $interest = DecimalAmount::add($interest, (string) $line->interest_due);
        }
        $this->assertSame('1000.000000000', $principal);
        $this->assertSame('30.000000000', $interest);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_verified_disbursement_and_installment_payment_post_balanced_journals(): void
    {
        $f = $this->fixture();
        $credit = app(CreditService::class);
        $contract = $credit->approve($f['application'], $f['admin']->id, now()->toDateString());
        $disbursement = $credit->recordDisbursement($contract, $f['admin']->id, '1000', 'BANK-OUT-001');
        $this->assertSame('pending_verification', $disbursement->status);
        $this->assertDatabaseCount('accounting_journals', 0);

        $verifiedDisbursement = $credit->verifyTransaction($disbursement, $f['admin']->id, '1', app(JournalPostingService::class));
        $this->assertSame('verified', $verifiedDisbursement->status);
        $this->assertSame('active', $contract->fresh()->status);
        $disbursementJournal = AccountingJournal::query()->findOrFail($verifiedDisbursement->accounting_journal_id);
        $this->assertSame('posted', $disbursementJournal->status);

        $installment = $contract->installments()->firstOrFail();
        $payment = $credit->recordInstallmentPayment($contract->fresh(), $installment, $f['customer']->id, (string) $installment->total_due, 'BANK-IN-001');
        $this->assertSame('pending_verification', $payment->status);
        $verifiedPayment = $credit->verifyTransaction($payment, $f['admin']->id, '1', app(JournalPostingService::class));
        $this->assertSame('verified', $verifiedPayment->status);
        $this->assertSame('paid', $installment->fresh()->status);
        $this->assertNotNull($verifiedPayment->accounting_journal_id);
        $journal = AccountingJournal::query()->with('lines')->findOrFail($verifiedPayment->accounting_journal_id);
        $this->assertSame('posted', $journal->status);
        $debits = '0.000000000';
        $credits = '0.000000000';
        foreach ($journal->lines as $line) {
            $debits = DecimalAmount::add($debits, (string) $line->base_debit);
            $credits = DecimalAmount::add($credits, (string) $line->base_credit);
        }
        $this->assertSame($debits, $credits);
    }

    public function test_pending_installment_submissions_reserve_the_outstanding_amount(): void
    {
        $f = $this->fixture();
        $contract = app(CreditService::class)->approve($f['application'], $f['admin']->id, now()->toDateString());
        $contract->forceFill(['status' => 'active'])->save();
        $installment = $contract->installments()->firstOrFail();
        app(CreditService::class)->recordInstallmentPayment($contract, $installment, $f['customer']->id, '100', 'RESERVE-001');

        $this->expectException(\\Illuminate\\Validation\\ValidationException::class);
        app(CreditService::class)->recordInstallmentPayment($contract, $installment, $f['customer']->id, (string) $installment->total_due, 'RESERVE-002');
    }

    public function test_only_one_pending_disbursement_can_be_recorded(): void
    {
        $f = $this->fixture();
        $contract = app(CreditService::class)->approve($f['application'], $f['admin']->id, now()->toDateString());
        app(CreditService::class)->recordDisbursement($contract, $f['admin']->id, '1000', 'DISBURSE-001');

        $this->expectException(\\RuntimeException::class);
        app(CreditService::class)->recordDisbursement($contract, $f['admin']->id, '1000', 'DISBURSE-002');
    }

    public function test_customer_cannot_submit_payment_above_installment_outstanding(): void
    {
        $f = $this->fixture();
        $contract = app(CreditService::class)->approve($f['application'], $f['admin']->id, now()->toDateString());
        $contract->forceFill(['status' => 'active'])->save();
        $installment = $contract->installments()->firstOrFail();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(CreditService::class)->recordInstallmentPayment($contract, $installment, $f['customer']->id, '9999', 'OVERPAY');
    }
}
