<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingBankAccount;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\InventoryAccountMapping;
use App\Models\PlatformCurrency;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptLine;
use App\Models\Role;
use App\Models\Store;
use App\Models\Supplier;
use App\Models\SupplierInvoiceReceiptAllocation;
use App\Models\SupplierInvoicePayment;
use App\Models\SupplierStatement;
use App\Models\SupplierStatementImport;
use App\Models\SupplierInvoiceAccountMapping;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Warehouse;
use App\Services\Accounting\JournalPostingService;
use App\Services\Accounting\SupplierInvoiceMatchingService;
use App\Services\Accounting\SupplierInvoicePaymentService;
use App\Services\Accounting\SupplierStatementReconciliationService;
use App\Services\Accounting\SupplierStatementCsvImportService;
use App\Services\Inventory\PurchaseReceivingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SupplierInvoiceMatchingTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(int $receivedQuantity = 4): array
    {
        $user = User::query()->create(['name' => 'Supplier Invoice Vendor', 'email' => 'supplier-invoice-vendor@example.test', 'password' => 'secret-password']);
        $user->roles()->attach(Role::query()->where('slug', 'vendor')->value('id'));
        $profile = VendorProfile::query()->create(['user_id' => $user->id, 'business_name' => 'Supplier Invoice Vendor Ltd', 'verification_status' => 'approved']);
        $store = Store::query()->create(['vendor_profile_id' => $profile->id, 'name' => 'Supplier Invoice Store', 'slug' => 'supplier-invoice-store', 'status' => 'active']);
        $product = $store->products()->create(['name' => 'Invoice Match Item', 'slug' => 'invoice-match-item', 'sku' => 'SIM-1', 'product_type' => 'physical', 'condition' => 'new', 'stock_quantity' => 0, 'track_inventory' => true, 'status' => 'active', 'visibility' => 'public', 'published_at' => now()]);
        $warehouse = Warehouse::query()->create(['store_id' => $store->id, 'code' => 'SIM', 'name' => 'Supplier Invoice Warehouse', 'is_default' => true, 'is_active' => true, 'timezone' => 'UTC']);
        $year = AccountingFiscalYear::query()->create(['code' => 'FY-SI-2026', 'name' => 'Supplier Invoice FY 2026', 'base_currency_code' => 'USD', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        AccountingPeriod::query()->create(['fiscal_year_id' => $year->id, 'code' => '2026-12', 'name' => 'December 2026', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31', 'status' => 'open']);
        $inventory = AccountingAccount::query()->create(['code' => 'SI-1400', 'name' => 'Supplier Invoice Inventory', 'account_class' => 'asset', 'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true, 'is_active' => true]);
        $grni = AccountingAccount::query()->create(['code' => 'SI-2100', 'name' => 'Supplier Invoice GRNI', 'account_class' => 'liability', 'normal_balance' => 'credit', 'level' => 1, 'allows_posting' => true, 'is_active' => true]);
        $payable = AccountingAccount::query()->create(['code' => 'SI-2200', 'name' => 'Supplier Accounts Payable', 'account_class' => 'liability', 'normal_balance' => 'credit', 'level' => 1, 'allows_posting' => true, 'is_active' => true]);
        $variance = AccountingAccount::query()->create(['code' => 'SI-5100', 'name' => 'Purchase Price Variance', 'account_class' => 'expense', 'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true, 'is_active' => true]);
        $bankLedger = AccountingAccount::query()->create(['code' => 'SI-1010', 'name' => 'Supplier Payments Bank', 'account_class' => 'asset', 'normal_balance' => 'debit', 'level' => 1, 'allows_posting' => true, 'is_active' => true]);
        $bank = AccountingBankAccount::query()->create(['accounting_account_id' => $bankLedger->id, 'bank_name' => 'Test Bank', 'account_name' => 'Operating Account', 'account_reference' => 'TEST-001', 'currency_code' => 'USD', 'is_active' => true, 'created_by' => $user->id]);
        InventoryAccountMapping::query()->create([
            'store_id' => $store->id, 'inventory_account_id' => $inventory->id, 'grni_account_id' => $grni->id,
            'created_by' => $user->id, 'updated_by' => $user->id,
        ]);
        SupplierInvoiceAccountMapping::query()->create(['store_id' => $store->id, 'accounts_payable_account_id' => $payable->id, 'purchase_price_variance_account_id' => $variance->id, 'created_by' => $user->id, 'updated_by' => $user->id]);
        $supplier = Supplier::query()->create(['store_id' => $store->id, 'name' => 'Global Components', 'code' => 'GCOMP', 'currency_code' => 'EUR', 'is_active' => true]);
        $order = PurchaseOrder::query()->create([
            'store_id' => $store->id, 'supplier_id' => $supplier->id, 'reference' => 'PO-SI-1', 'status' => 'approved',
            'currency_code' => 'EUR', 'base_currency_code' => 'USD', 'exchange_rate_to_base' => '1.100000000000',
            'ordered_at' => '2026-12-01', 'created_by' => $user->id, 'approved_by' => $user->id, 'approved_at' => now(),
        ]);
        $orderLine = PurchaseOrderLine::query()->create([
            'purchase_order_id' => $order->id, 'product_id' => $product->id, 'stock_key' => 'product:'.$product->id,
            'ordered_quantity' => 10, 'received_quantity' => 0, 'unit_cost' => '2.500000',
        ]);
        $receipt = PurchaseReceipt::query()->create([
            'store_id' => $store->id, 'purchase_order_id' => $order->id, 'warehouse_id' => $warehouse->id,
            'reference' => 'GR-SI-1', 'status' => 'draft', 'received_at' => '2026-12-01', 'created_by' => $user->id,
        ]);
        $receiptLine = PurchaseReceiptLine::query()->create(['purchase_receipt_id' => $receipt->id, 'purchase_order_line_id' => $orderLine->id, 'received_quantity' => $receivedQuantity]);
        app(PurchaseReceivingService::class)->post($receipt, $user->id);

        return compact('user','store','supplier','order','orderLine','receipt','receiptLine','inventory','grni','payable','variance','bank','bankLedger');
    }

    private function invoice(array $fixture, string $number, int $quantity, string $unitCost = '2.500000000'): \App\Models\SupplierInvoice
    {
        return app(SupplierInvoiceMatchingService::class)->createDraft([
            'purchase_order_id' => $fixture['order']->id,
            'supplier_invoice_number' => $number,
            'currency_code' => 'EUR',
            'invoice_date' => '2026-12-01',
            'exchange_rate_to_base' => '1.100000000000',
        ], [[
            'purchase_order_line_id' => $fixture['orderLine']->id,
            'invoiced_quantity' => $quantity,
            'unit_cost' => $unitCost,
        ]], $fixture['user']->id);
    }

    public function test_supplier_invoice_matches_posted_receipt_and_clears_grni_into_accounts_payable(): void
    {
        $fixture = $this->fixture(4);
        $invoice = $this->invoice($fixture, 'SUP-INV-001', 4);
        $service = app(SupplierInvoiceMatchingService::class);
        $matched = $service->match($invoice, $fixture['user']->id);
        $this->assertSame('matched', $matched->status);
        $this->assertSame('11.000000000', (string) $matched->matched_grni_base_total);
        $this->assertSame('11.000000000', (string) $matched->invoice_base_total);
        $this->assertSame('0.000000000', (string) $matched->price_variance_base_total);

        $posted = $service->post($matched, $fixture['user']->id, app(JournalPostingService::class));
        $this->assertSame('posted', $posted->status);
        $journal = AccountingJournal::query()->where('source_type', 'supplier_invoice')->where('source_id', $invoice->id)->with('lines')->firstOrFail();
        $this->assertSame('posted', $journal->status);
        $this->assertCount(2, $journal->lines);
        $this->assertSame('11.000000000', (string) $journal->lines->where('account_id', $fixture['grni']->id)->first()->debit);
        $this->assertSame('11.000000000', (string) $journal->lines->where('account_id', $fixture['payable']->id)->first()->credit);
        $this->assertDatabaseHas('supplier_invoice_receipt_allocations', ['supplier_invoice_line_id' => $invoice->lines()->value('id'), 'purchase_receipt_line_id' => $fixture['receiptLine']->id, 'matched_quantity' => 4, 'grni_base_value' => '11.000000000']);
        $this->assertSame('posted', $service->post($posted, $fixture['user']->id, app(JournalPostingService::class))->status);
        $this->assertDatabaseCount('accounting_journals', 2);
    }

    public function test_invoice_price_difference_posts_to_configured_variance_expense(): void
    {
        $fixture = $this->fixture(4);
        $invoice = $this->invoice($fixture, 'SUP-INV-002', 4, '3.000000000');
        $service = app(SupplierInvoiceMatchingService::class);
        $matched = $service->match($invoice, $fixture['user']->id);
        $this->assertSame('11.000000000', (string) $matched->matched_grni_base_total);
        $this->assertSame('13.200000000', (string) $matched->invoice_base_total);
        $this->assertSame('2.200000000', (string) $matched->price_variance_base_total);
        $posted = $service->post($matched, $fixture['user']->id, app(JournalPostingService::class));
        $journal = $posted->journal()->with('lines')->firstOrFail();
        $variance = $journal->lines->firstWhere('account_id', $fixture['variance']->id);
        $this->assertNotNull($variance);
        $this->assertSame('2.200000000', (string) $variance->debit);
        $this->assertSame(3, $journal->lines->count());
    }

    public function test_invoice_quantity_cannot_exceed_posted_uninvoiced_receipts(): void
    {
        $fixture = $this->fixture(3);
        $invoice = $this->invoice($fixture, 'SUP-INV-003', 4);
        try {
            app(SupplierInvoiceMatchingService::class)->match($invoice, $fixture['user']->id);
            $this->fail('Invoice quantity greater than posted receipt quantity must fail.');
        } catch (ValidationException) {
            $this->assertSame('draft', $invoice->fresh()->status);
            $this->assertSame(0, SupplierInvoiceReceiptAllocation::query()->count());
        }
    }

    public function test_a_receipt_quantity_cannot_be_invoiced_twice_across_supplier_invoices(): void
    {
        $fixture = $this->fixture(4);
        $service = app(SupplierInvoiceMatchingService::class);
        $first = $service->match($this->invoice($fixture, 'SUP-INV-004', 3), $fixture['user']->id);
        $this->assertSame('matched', $first->status);
        $second = $this->invoice($fixture, 'SUP-INV-005', 2);
        try {
            $service->match($second, $fixture['user']->id);
            $this->fail('Previously invoiced receipt quantities must not be matched again.');
        } catch (ValidationException) {
            $this->assertSame('draft', $second->fresh()->status);
            $this->assertSame(3, (int) SupplierInvoiceReceiptAllocation::query()->sum('matched_quantity'));
        }
    }

    public function test_supplier_invoice_supports_partial_and_final_payments_with_balanced_native_journals(): void
    {
        $fixture = $this->fixture(4);
        $invoice = $this->invoice($fixture, 'SUP-INV-PAY-001', 4);
        $matching = app(SupplierInvoiceMatchingService::class);
        $matching->post($matching->match($invoice, $fixture['user']->id), $fixture['user']->id, app(JournalPostingService::class));
        $service = app(SupplierInvoicePaymentService::class);
        $first = $service->recordAndPost([
            'supplier_invoice_id' => $invoice->id, 'bank_account_id' => $fixture['bank']->id,
            'payment_reference' => 'BANK-REF-001', 'payment_method' => 'bank_transfer',
            'currency_code' => 'EUR', 'amount' => '5.000000000',
            'exchange_rate_to_base' => '1.100000000000', 'payment_date' => '2026-12-01',
        ], $fixture['user']->id, app(JournalPostingService::class));
        $this->assertSame('posted', $first->status);
        $this->assertSame('5.500000000', (string) $first->base_amount);
        $this->assertSame('5.500000000', (string) $first->journal->lines->where('account_id', $fixture['payable']->id)->first()->debit);
        $second = $service->recordAndPost([
            'supplier_invoice_id' => $invoice->id, 'bank_account_id' => $fixture['bank']->id,
            'payment_reference' => 'BANK-REF-002', 'payment_method' => 'bank_transfer',
            'currency_code' => 'EUR', 'amount' => '5.000000000',
            'exchange_rate_to_base' => '1.100000000000', 'payment_date' => '2026-12-01',
        ], $fixture['user']->id, app(JournalPostingService::class));
        $this->assertSame('5.500000000', (string) $second->base_amount);
        $this->assertSame('10', (string) $invoice->payments()->sum('amount'));
        $this->assertSame(2, AccountingJournal::query()->where('source_type', 'supplier_invoice_payment')->count());
    }

    public function test_supplier_invoice_payment_rejects_overpayment_and_reuses_same_reference_idempotently(): void
    {
        $fixture = $this->fixture(4);
        $invoice = $this->invoice($fixture, 'SUP-INV-PAY-002', 4);
        $matching = app(SupplierInvoiceMatchingService::class);
        $matching->post($matching->match($invoice, $fixture['user']->id), $fixture['user']->id, app(JournalPostingService::class));
        $service = app(SupplierInvoicePaymentService::class);
        $data = [
            'supplier_invoice_id' => $invoice->id, 'bank_account_id' => $fixture['bank']->id,
            'payment_reference' => 'BANK-REF-IDEMPOTENT', 'payment_method' => 'bank_transfer',
            'currency_code' => 'EUR', 'amount' => '10.000000000',
            'exchange_rate_to_base' => '1.100000000000', 'payment_date' => '2026-12-01',
        ];
        $one = $service->recordAndPost($data, $fixture['user']->id, app(JournalPostingService::class));
        $two = $service->recordAndPost($data, $fixture['user']->id, app(JournalPostingService::class));
        $this->assertSame($one->id, $two->id);
        $this->assertSame('11.000000000', (string) $one->base_amount);
        $data['payment_reference'] = 'BANK-REF-OVER';
        $data['amount'] = '0.000000001';
        try {
            $service->recordAndPost($data, $fixture['user']->id, app(JournalPostingService::class));
            $this->fail('An overpayment must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(1, SupplierInvoicePayment::query()->count());
        }
    }


    public function test_supplier_payment_rejects_closed_period_and_posted_payment_is_immutable(): void
    {
        $fixture = $this->fixture(4);
        $invoice = $this->invoice($fixture, 'SUP-INV-PAY-003', 4);
        $matching = app(SupplierInvoiceMatchingService::class);
        $matching->post($matching->match($invoice, $fixture['user']->id), $fixture['user']->id, app(JournalPostingService::class));
        AccountingPeriod::query()->where('code', '2026-12')->update(['status' => 'closed']);
        $data = [
            'supplier_invoice_id' => $invoice->id, 'bank_account_id' => $fixture['bank']->id,
            'payment_reference' => 'BANK-REF-CLOSED', 'payment_method' => 'bank_transfer',
            'currency_code' => 'EUR', 'amount' => '10.000000000',
            'exchange_rate_to_base' => '1.100000000000', 'payment_date' => '2026-12-01',
        ];
        try {
            app(SupplierInvoicePaymentService::class)->recordAndPost($data, $fixture['user']->id, app(JournalPostingService::class));
            $this->fail('A closed accounting period must reject supplier payment posting.');
        } catch (ValidationException) {
            $this->assertSame(0, SupplierInvoicePayment::query()->count());
        }

        AccountingPeriod::query()->where('code', '2026-12')->update(['status' => 'open']);
        $data['payment_reference'] = 'BANK-REF-IMMUTABLE';
        $payment = app(SupplierInvoicePaymentService::class)->recordAndPost($data, $fixture['user']->id, app(JournalPostingService::class));
        try {
            $payment->update(['payment_reference' => 'MUTATED']);
            $this->fail('Posted supplier payment snapshots must be immutable.');
        } catch (\RuntimeException) {
            $this->assertSame('BANK-REF-IMMUTABLE', $payment->fresh()->payment_reference);
        }
    }



    public function test_admin_can_attach_private_remittance_evidence_to_a_posted_supplier_payment(): void
    {
        Storage::fake('local');
        $fixture = $this->fixture(4);
        $invoice = $this->invoice($fixture, 'SUP-INV-REMIT-001', 4);
        $matching = app(SupplierInvoiceMatchingService::class);
        $matching->post($matching->match($invoice, $fixture['user']->id), $fixture['user']->id, app(JournalPostingService::class));
        $payment = app(SupplierInvoicePaymentService::class)->recordAndPost([
            'supplier_invoice_id' => $invoice->id, 'bank_account_id' => $fixture['bank']->id,
            'payment_reference' => 'BANK-REMIT-001', 'payment_method' => 'bank_transfer',
            'currency_code' => 'EUR', 'amount' => '10.000000000',
            'exchange_rate_to_base' => '1.100000000000', 'payment_date' => '2026-12-01',
        ], $fixture['user']->id, app(JournalPostingService::class));

        $adminRole = Role::query()->firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $fixture['user']->roles()->attach($adminRole->id);
        $this->actingAs($fixture['user'])->post(route('admin.supplier-payments.remittance.store', $payment), [
            'file' => UploadedFile::fake()->create('bank-remittance.pdf', 120, 'application/pdf'),
            'description' => 'Bank transfer confirmation',
        ])->assertRedirect();

        $document = $payment->documents()->firstOrFail();
        $this->assertSame('supplier_invoice_payment', $document->documentable_type);
        $this->assertSame('supplier_remittance', $document->category);
        $this->assertSame('private', $document->visibility);
        $this->assertSame($fixture['user']->id, (int) $document->uploaded_by);
        Storage::disk('local')->assertExists($document->storage_path);
    }



    public function test_supplier_statement_reconciles_invoice_and_payment_and_proves_closing_balance(): void
    {
        $fixture = $this->fixture(4);
        $invoice = $this->invoice($fixture, 'SUP-STMT-INV-001', 4);
        $matching = app(SupplierInvoiceMatchingService::class);
        $matching->post($matching->match($invoice, $fixture['user']->id), $fixture['user']->id, app(JournalPostingService::class));
        $payment = app(SupplierInvoicePaymentService::class)->recordAndPost([
            'supplier_invoice_id' => $invoice->id, 'bank_account_id' => $fixture['bank']->id,
            'payment_reference' => 'SUP-STMT-PAY-001', 'payment_method' => 'bank_transfer',
            'currency_code' => 'EUR', 'amount' => '5.000000000',
            'exchange_rate_to_base' => '1.100000000000', 'payment_date' => '2026-12-01',
        ], $fixture['user']->id, app(JournalPostingService::class));

        $service = app(SupplierStatementReconciliationService::class);
        $statement = $service->createDraft([
            'supplier_id' => $fixture['supplier']->id, 'statement_reference' => 'STATEMENT-001',
            'currency_code' => 'EUR', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => '0', 'closing_balance' => '5',
        ], $fixture['user']->id);
        $invoiceLine = $service->addLine($statement, [
            'entry_type' => 'invoice', 'transaction_date' => '2026-12-01',
            'external_reference' => 'SUP-STMT-INV-001', 'signed_amount' => '10',
        ]);
        $paymentLine = $service->addLine($statement, [
            'entry_type' => 'payment', 'transaction_date' => '2026-12-01',
            'external_reference' => 'SUP-STMT-PAY-001', 'signed_amount' => '-5',
        ]);
        $this->assertSame($invoice->id, $service->matchLine($invoiceLine, $fixture['user']->id)->matched_supplier_invoice_id);
        $this->assertSame($payment->id, $service->matchLine($paymentLine, $fixture['user']->id)->matched_supplier_invoice_payment_id);
        $completed = $service->complete($statement, $fixture['user']->id);
        $this->assertSame('completed', $completed->status);
        $this->assertSame(2, $completed->lines->count());
        $this->assertSame(1, SupplierStatement::query()->where('status', 'completed')->count());
        try {
            $invoiceLine->update(['description' => 'mutated']);
            $this->fail('Matched supplier statement lines must be immutable.');
        } catch (\RuntimeException) {
            $this->assertSame('SUP-STMT-INV-001', $invoiceLine->fresh()->external_reference);
        }
    }

    public function test_supplier_statement_requires_exact_supplier_currency_and_closing_balance_proof(): void
    {
        $fixture = $this->fixture(4);
        $invoice = $this->invoice($fixture, 'SUP-STMT-INV-002', 4);
        $matching = app(SupplierInvoiceMatchingService::class);
        $matching->post($matching->match($invoice, $fixture['user']->id), $fixture['user']->id, app(JournalPostingService::class));
        $service = app(SupplierStatementReconciliationService::class);
        $statement = $service->createDraft([
            'supplier_id' => $fixture['supplier']->id, 'statement_reference' => 'STATEMENT-002',
            'currency_code' => 'EUR', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => '0', 'closing_balance' => '9',
        ], $fixture['user']->id);
        $line = $service->addLine($statement, [
            'entry_type' => 'invoice', 'transaction_date' => '2026-12-01',
            'external_reference' => 'SUP-STMT-INV-002', 'signed_amount' => '10',
        ]);
        $service->matchLine($line, $fixture['user']->id);
        try {
            $service->complete($statement, $fixture['user']->id);
            $this->fail('A closing balance that does not reconcile must be rejected.');
        } catch (ValidationException) {
            $this->assertSame('draft', $statement->fresh()->status);
        }
    }



    public function test_supplier_statement_csv_import_stores_private_source_and_rejects_duplicate_file(): void
    {
        Storage::fake('local');
        $fixture = $this->fixture(4);
        $csv = "transaction_date,entry_type,external_reference,description,signed_amount\n"
            ."2026-12-01,invoice,SUP-CSV-INV-001,Goods invoice,10.000000000\n"
            ."2026-12-02,payment,SUP-CSV-PAY-001,Bank transfer,-4.000000000\n";
        $file = UploadedFile::fake()->createWithContent('supplier-statement.csv', $csv);
        $service = app(SupplierStatementCsvImportService::class);
        $statement = $service->import($file, [
            'supplier_id' => $fixture['supplier']->id,
            'statement_reference' => 'CSV-STATEMENT-001',
            'currency_code' => 'EUR',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'opening_balance' => '0',
            'closing_balance' => '6',
        ], $fixture['user']->id);

        $this->assertSame(2, $statement->lines->count());
        $this->assertSame('draft', $statement->status);
        $this->assertSame(2, $statement->import->imported_rows);
        Storage::disk('local')->assertExists($statement->import->storage_path);
        $this->assertSame(hash('sha256', $csv), $statement->import->sha256);

        try {
            $duplicate = UploadedFile::fake()->createWithContent('duplicate.csv', $csv);
            $service->import($duplicate, [
                'supplier_id' => $fixture['supplier']->id,
                'statement_reference' => 'CSV-STATEMENT-DUPLICATE',
                'currency_code' => 'EUR',
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'opening_balance' => '0',
                'closing_balance' => '6',
            ], $fixture['user']->id);
            $this->fail('A duplicate supplier statement file must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(1, SupplierStatement::query()->count());
        }
    }



    public function test_supplier_statement_csv_import_rejects_malformed_rows_without_partial_database_records(): void
    {
        Storage::fake('local');
        $fixture = $this->fixture(4);
        $csv = "transaction_date,entry_type,external_reference,description,signed_amount\n"
            ."2026-12-01,invoice,SUP-CSV-BAD-001,Wrong date,10.00\n"
            ."2026-12-02,payment,SUP-CSV-BAD-002,Wrong sign,4.00\n";
        $file = UploadedFile::fake()->createWithContent('invalid-statement.csv', $csv);
        try {
            app(SupplierStatementCsvImportService::class)->import($file, [
                'supplier_id' => $fixture['supplier']->id,
                'statement_reference' => 'CSV-STATEMENT-BAD',
                'currency_code' => 'EUR',
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'opening_balance' => '0',
                'closing_balance' => '14',
            ], $fixture['user']->id);
            $this->fail('Invalid invoice/payment signed amounts must be rejected.');
        } catch (ValidationException) {
            $this->assertSame(0, SupplierStatement::query()->count());
            $this->assertSame(0, SupplierStatementImport::query()->count());
            $this->assertSame([], Storage::disk('local')->allFiles('supplier-statements'));
        }
    }


}
