<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('accounting_account_id')->unique()->constrained('accounting_accounts')->restrictOnDelete();
            $table->string('bank_name', 120);
            $table->string('account_name', 120);
            $table->string('account_reference', 80)->nullable();
            $table->char('currency_code', 3);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_active', 'bank_name']);
        });

        Schema::create('bank_reconciliations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_account_id')->constrained('accounting_bank_accounts')->restrictOnDelete();
            $table->date('statement_date');
            $table->decimal('statement_ending_balance', 24, 9);
            $table->char('currency_code', 3);
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['bank_account_id', 'statement_date', 'status'], 'bank_recon_account_date_status_idx');
        });

        Schema::create('bank_statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained('bank_reconciliations')->restrictOnDelete();
            $table->date('transaction_date');
            $table->string('bank_reference', 120)->nullable();
            $table->string('description', 255);
            $table->decimal('signed_amount', 24, 9);
            $table->foreignId('matched_journal_line_id')->nullable()->unique()->constrained('accounting_journal_lines')->restrictOnDelete();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at')->nullable();
            $table->timestamps();
            $table->index(['bank_reconciliation_id', 'transaction_date'], 'bank_statement_lines_reconciliation_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('accounting_bank_accounts');
    }
};
