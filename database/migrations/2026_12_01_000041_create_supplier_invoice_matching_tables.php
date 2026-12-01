<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_account_mappings', function (Blueprint $table): void {
            $table->unsignedBigInteger('accounts_payable_account_id')->nullable()->after('grni_account_id');
            $table->foreign('accounts_payable_account_id', 'inv_map_ap_fk')->references('id')->on('accounting_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('purchase_price_variance_account_id')->nullable()->after('accounts_payable_account_id');
            $table->foreign('purchase_price_variance_account_id', 'inv_map_variance_fk')->references('id')->on('accounting_accounts')->restrictOnDelete();
        });

        Schema::create('supplier_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->string('supplier_invoice_number', 80);
            $table->string('status', 20)->default('draft');
            $table->char('currency_code', 3);
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->decimal('exchange_rate_to_base', 24, 12);
            $table->decimal('subtotal', 24, 9)->default(0);
            $table->decimal('tax_total', 24, 9)->default(0);
            $table->decimal('grand_total', 24, 9)->default(0);
            $table->decimal('matched_grni_base_total', 24, 9)->nullable();
            $table->decimal('invoice_base_total', 24, 9)->nullable();
            $table->decimal('price_variance_base_total', 24, 9)->nullable();
            $table->string('tax_status', 30)->default('not_assessed');
            $table->foreignId('accounting_journal_id')->nullable()->constrained('accounting_journals')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'supplier_id', 'supplier_invoice_number'], 'supplier_invoice_vendor_number_unique');
            $table->index(['store_id', 'status', 'invoice_date'], 'supplier_invoice_status_date_idx');
        });

        Schema::create('supplier_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('invoiced_quantity');
            $table->decimal('unit_cost', 24, 9);
            $table->decimal('line_subtotal', 24, 9);
            $table->timestamps();
            $table->unique(['supplier_invoice_id', 'purchase_order_line_id'], 'supplier_invoice_po_line_unique');
        });

        Schema::create('supplier_invoice_receipt_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('supplier_invoice_line_id');
            $table->foreign('supplier_invoice_line_id', 'sup_inv_alloc_line_fk')->references('id')->on('supplier_invoice_lines')->cascadeOnDelete();
            $table->unsignedBigInteger('purchase_receipt_line_id');
            $table->foreign('purchase_receipt_line_id', 'sup_inv_alloc_receipt_fk')->references('id')->on('purchase_receipt_lines')->restrictOnDelete();
            $table->unsignedBigInteger('matched_quantity');
            $table->decimal('grni_base_value', 24, 9);
            $table->timestamps();
            $table->unique(['supplier_invoice_line_id', 'purchase_receipt_line_id'], 'supplier_invoice_receipt_alloc_unique');
            $table->index('purchase_receipt_line_id', 'supplier_invoice_receipt_line_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_invoice_receipt_allocations');
        Schema::dropIfExists('supplier_invoice_lines');
        Schema::dropIfExists('supplier_invoices');
        $driver = Schema::getConnection()->getDriverName();
        Schema::table('inventory_account_mappings', function (Blueprint $table) use ($driver): void {
            if ($driver !== 'sqlite') {
                $table->dropForeign('inv_map_variance_fk');
                $table->dropForeign('inv_map_ap_fk');
            }
            $table->dropColumn(['purchase_price_variance_account_id', 'accounts_payable_account_id']);
        });
    }
};
