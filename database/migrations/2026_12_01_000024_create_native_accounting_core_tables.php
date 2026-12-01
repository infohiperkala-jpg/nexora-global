<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_fiscal_years', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_on', 'ends_on']);
        });

        Schema::create('accounting_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('accounting_fiscal_years')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['fiscal_year_id', 'code']);
            $table->index(['status', 'starts_on', 'ends_on']);
        });

        Schema::create('accounting_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('accounting_accounts')->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->string('name', 160);
            $table->string('account_class', 24);
            $table->string('normal_balance', 8);
            $table->unsignedSmallInteger('level')->default(1);
            $table->boolean('allows_posting')->default(true);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['parent_id', 'is_active', 'code']);
            $table->index(['account_class', 'normal_balance']);
        });

        Schema::create('accounting_journals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('accounting_fiscal_years')->restrictOnDelete();
            $table->foreignId('period_id')->constrained('accounting_periods')->restrictOnDelete();
            $table->string('journal_number', 50)->unique();
            $table->date('document_date');
            $table->date('accounting_date');
            $table->string('source_type', 100)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('description', 255);
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reversed_by_journal_id')->nullable()->constrained('accounting_journals')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['source_type', 'source_id'], 'accounting_journal_source_unique');
            $table->index(['fiscal_year_id', 'period_id', 'status', 'accounting_date'], 'acct_journal_period_status_date_idx');
        });

        Schema::create('accounting_journal_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('journal_id')->constrained('accounting_journals')->restrictOnDelete();
            $table->foreignId('account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->decimal('debit', 24, 9)->default(0);
            $table->decimal('credit', 24, 9)->default(0);
            $table->decimal('base_debit', 24, 9)->default(0);
            $table->decimal('base_credit', 24, 9)->default(0);
            $table->decimal('exchange_rate', 24, 12)->default(1);
            $table->string('description', 255)->nullable();
            $table->timestamps();
            $table->index(['account_id', 'currency_code']);
            $table->index(['journal_id', 'account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_journal_lines');
        Schema::dropIfExists('accounting_journals');
        Schema::dropIfExists('accounting_accounts');
        Schema::dropIfExists('accounting_periods');
        Schema::dropIfExists('accounting_fiscal_years');
    }
};
