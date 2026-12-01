<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_products', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->char('currency_code', 3);
            $table->decimal('minimum_principal', 24, 9);
            $table->decimal('maximum_principal', 24, 9);
            $table->unsignedSmallInteger('monthly_interest_bps')->default(0);
            $table->unsignedSmallInteger('maximum_term_months');
            $table->foreignId('loan_receivable_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('interest_income_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->text('terms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'currency_code']);
        });

        Schema::create('credit_applications', function (Blueprint $table): void {
            $table->id();
            $table->string('application_number', 48)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('credit_product_id')->constrained('credit_products')->restrictOnDelete();
            $table->decimal('requested_principal', 24, 9);
            $table->unsignedSmallInteger('requested_term_months');
            $table->string('purpose', 500);
            $table->string('status', 24)->default('submitted');
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at'], 'credit_apps_user_status_idx');
            $table->index(['status', 'created_at'], 'credit_apps_queue_idx');
        });

        Schema::create('credit_contracts', function (Blueprint $table): void {
            $table->id();
            $table->string('contract_number', 48)->unique();
            $table->foreignId('credit_application_id')->unique()->constrained('credit_applications')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('credit_product_id')->constrained('credit_products')->restrictOnDelete();
            $table->foreignId('loan_receivable_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('cash_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('interest_income_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->decimal('principal_amount', 24, 9);
            $table->decimal('monthly_interest_bps_snapshot', 12, 4);
            $table->decimal('total_interest', 24, 9);
            $table->decimal('total_due', 24, 9);
            $table->unsignedSmallInteger('term_months');
            $table->date('first_due_date');
            $table->string('status', 32)->default('approved_pending_disbursement');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('disbursed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('disbursed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at'], 'credit_contracts_user_status_idx');
        });

        Schema::create('credit_installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('credit_contract_id')->constrained('credit_contracts')->restrictOnDelete();
            $table->unsignedSmallInteger('installment_number');
            $table->date('due_date');
            $table->decimal('principal_due', 24, 9);
            $table->decimal('interest_due', 24, 9);
            $table->decimal('total_due', 24, 9);
            $table->decimal('principal_paid', 24, 9)->default(0);
            $table->decimal('interest_paid', 24, 9)->default(0);
            $table->string('status', 16)->default('scheduled');
            $table->timestamps();
            $table->unique(['credit_contract_id', 'installment_number'], 'credit_installment_number_unique');
            $table->index(['due_date', 'status'], 'credit_installments_due_status_idx');
        });

        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_number', 48)->unique();
            $table->foreignId('credit_contract_id')->constrained('credit_contracts')->restrictOnDelete();
            $table->foreignId('credit_installment_id')->nullable()->constrained('credit_installments')->restrictOnDelete();
            $table->string('transaction_type', 20);
            $table->decimal('amount', 24, 9);
            $table->decimal('principal_component', 24, 9)->default(0);
            $table->decimal('interest_component', 24, 9)->default(0);
            $table->decimal('exchange_rate', 24, 12)->default(1);
            $table->foreignId('accounting_journal_id')->nullable()->constrained('accounting_journals')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->string('external_reference', 120)->nullable();
            $table->string('status', 20)->default('pending_verification');
            $table->text('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['credit_contract_id', 'status', 'created_at'], 'credit_tx_contract_status_idx');
            $table->index(['transaction_type', 'status'], 'credit_tx_type_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('credit_installments');
        Schema::dropIfExists('credit_contracts');
        Schema::dropIfExists('credit_applications');
        Schema::dropIfExists('credit_products');
    }
};
