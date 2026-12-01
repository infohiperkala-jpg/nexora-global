<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_invoice_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('supplier_invoice_id');
            $table->foreign('supplier_invoice_id', 'sup_inv_pay_invoice_fk')->references('id')->on('supplier_invoices')->restrictOnDelete();
            $table->unsignedBigInteger('bank_account_id');
            $table->foreign('bank_account_id', 'sup_inv_pay_bank_fk')->references('id')->on('accounting_bank_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('accounting_journal_id')->nullable();
            $table->foreign('accounting_journal_id', 'sup_inv_pay_journal_fk')->references('id')->on('accounting_journals')->restrictOnDelete();
            $table->string('payment_reference', 100);
            $table->string('payment_method', 24);
            $table->char('currency_code', 3);
            $table->decimal('amount', 24, 9);
            $table->decimal('exchange_rate_to_base', 24, 12);
            $table->decimal('base_amount', 24, 9);
            $table->date('payment_date');
            $table->string('status', 20)->default('posted');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->unique(['supplier_invoice_id', 'payment_reference'], 'sup_inv_payment_reference_unique');
            $table->index(['payment_date', 'status'], 'sup_inv_payment_date_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_invoice_payments');
    }
};
