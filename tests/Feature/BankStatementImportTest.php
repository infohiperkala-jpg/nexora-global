<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingBankAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\User;
use App\Services\Accounting\BankStatementImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BankStatementImportTest extends TestCase
{
    use RefreshDatabase;

    private function reconciliation(): array
    {
        $user = User::query()->create(['name' => 'Import Admin', 'email' => 'import@example.test', 'password' => 'secret-password']);
        $year = AccountingFiscalYear::query()->create([
            'code' => 'IMP26', 'name' => 'Import year', 'starts_on' => '2026-01-01',
            'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        AccountingPeriod::query()->create([
            'fiscal_year_id' => $year->id, 'code' => '2026-12', 'name' => 'December',
            'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'status' => 'open',
        ]);
        $ledger = AccountingAccount::query()->create([
            'code' => 'IMP-BANK', 'name' => 'Import bank', 'account_class' => 'asset',
            'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true,
            'is_system' => false, 'is_active' => true,
        ]);
        $bank = AccountingBankAccount::query()->create([
            'accounting_account_id' => $ledger->id, 'bank_name' => 'Import Bank',
            'account_name' => 'Current', 'currency_code' => 'EUR', 'created_by' => $user->id,
        ]);
        $reconciliation = BankReconciliation::query()->create([
            'bank_account_id' => $bank->id, 'statement_date' => '2026-12-31',
            'statement_ending_balance' => '250.00', 'currency_code' => 'EUR',
            'status' => 'draft', 'created_by' => $user->id,
        ]);

        return [$user, $reconciliation];
    }

    public function test_csv_import_is_audited_and_duplicate_rows_are_skipped_on_repeat_import(): void
    {
        [$user, $reconciliation] = $this->reconciliation();
        $csv = "date,description,amount,reference\n2026-12-01,Customer payment,125.50,REF-1\n2026-12-02,Bank fee,-2.50,REF-2\n2026-12-03,Repeated-looking transaction,-1.00,\n2026-12-03,Repeated-looking transaction,-1.00,\n";
        $file = UploadedFile::fake()->createWithContent('statement.csv', $csv);
        $service = app(BankStatementImportService::class);

        $first = $service->import($reconciliation, $file, $user->id);
        $second = $service->import($reconciliation->fresh(), UploadedFile::fake()->createWithContent('statement.csv', $csv), $user->id);

        $this->assertSame(4, $first['imported']);
        $this->assertSame(0, $first['duplicated']);
        $this->assertSame(0, $second['imported']);
        $this->assertSame(4, $second['duplicated']);
        $this->assertDatabaseCount('bank_statement_lines', 4);
        $this->assertDatabaseCount('bank_statement_imports', 2);
        $this->assertDatabaseHas('bank_statement_imports', ['rows_seen' => 4, 'rows_imported' => 0, 'rows_duplicated' => 4]);
    }

    public function test_ofx_sgml_import_reads_transactions_without_closing_transaction_tags(): void
    {
        [$user, $reconciliation] = $this->reconciliation();
        $ofx = "OFXHEADER:100\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKTRANLIST>\n"
            ."<STMTTRN><TRNTYPE>CREDIT<DTPOSTED>20261201120000<TRNAMT>75.25<FITID>OFX-1<NAME>Transfer from customer\n"
            ."</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";
        $result = app(BankStatementImportService::class)->import(
            $reconciliation,
            UploadedFile::fake()->createWithContent('statement.ofx', $ofx),
            $user->id
        );

        $this->assertSame(1, $result['imported']);
        $line = BankStatementLine::query()->where('bank_reconciliation_id', $reconciliation->id)->firstOrFail();
        $this->assertSame('2026-12-01', $line->transaction_date->toDateString());
        $this->assertSame('OFX-1', $line->bank_reference);
        $this->assertSame('75.250000000', $line->signed_amount);
    }

    public function test_import_rejects_rows_after_statement_date_and_invalid_amounts(): void
    {
        [$user, $reconciliation] = $this->reconciliation();
        $file = UploadedFile::fake()->createWithContent(
            'statement.csv',
            "date,description,amount\n2027-01-01,Future transaction,10\n"
        );

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(BankStatementImportService::class)->import($reconciliation, $file, $user->id);
    }
}
