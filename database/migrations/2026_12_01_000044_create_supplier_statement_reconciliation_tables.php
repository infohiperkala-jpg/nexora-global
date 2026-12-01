<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_statements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('supplier_id');
            $table->foreign('supplier_id', 'sup_stmt_supplier_fk')->references('id')->on('suppliers')->restrictOnDelete();
            $table->string('statement_reference', 100);
            $table->char('currency_code', 3);
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('opening_balance', 24, 9);
            $table->decimal('closing_balance', 24, 9);
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['supplier_id', 'statement_reference'], 'sup_stmt_supplier_ref_unique');
            $table->index(['supplier_id', 'period_start', 'period_end'], 'sup_stmt_supplier_period_idx');
        });

        Schema::create('supplier_statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('supplier_statement_id');
            $table->foreign('supplier_statement_id', 'sup_stmt_line_statement_fk')->references('id')->on('supplier_statements')->cascadeOnDelete();
            $table->string('entry_type', 16);
            $table->date('transaction_date');
            $table->string('external_reference', 100);
            $table->string('description', 500)->nullable();
            $table->decimal('signed_amount', 24, 9);
            $table->unsignedBigInteger('matched_supplier_invoice_id')->nullable();
            $table->foreign('matched_supplier_invoice_id', 'sup_stmt_line_invoice_fk')->references('id')->on('supplier_invoices')->restrictOnDelete();
            $table->unsignedBigInteger('matched_supplier_invoice_payment_id')->nullable();
            $table->foreign('matched_supplier_invoice_payment_id', 'sup_stmt_line_payment_fk')->references('id')->on('supplier_invoice_payments')->restrictOnDelete();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->unique('matched_supplier_invoice_id', 'sup_stmt_line_invoice_unique');
            $table->unique('matched_supplier_invoice_payment_id', 'sup_stmt_line_payment_unique');
            $table->index(['supplier_statement_id', 'transaction_date'], 'sup_stmt_line_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_statement_lines');
        Schema::dropIfExists('supplier_statements');
    }
};
