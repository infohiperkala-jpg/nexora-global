<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 120);
            $table->string('driver', 100);
            $table->string('connection_status', 24)->default('not_connected');
            $table->boolean('is_active')->default(false);
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
            $table->index(['is_active', 'connection_status']);
        });

        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->string('attempt_number', 50)->unique();
            $table->string('provider_reference', 190)->nullable()->index();
            $table->text('checkout_url')->nullable();
            $table->string('status', 30)->default('created');
            $table->decimal('amount', 24, 9);
            $table->char('currency_code', 3);
            $table->string('idempotency_key', 64);
            $table->text('failure_reason')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'idempotency_key'], 'payment_attempt_order_idempotency_unique');
            $table->index(['order_id', 'status']);
        });

        Schema::create('payment_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->string('provider_event_id', 190);
            $table->string('event_type', 100);
            $table->string('processing_status', 24)->default('received');
            $table->foreignId('payment_attempt_id')->nullable()->constrained('payment_attempts')->nullOnDelete();
            $table->string('payload_hash', 64);
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['payment_method_id', 'provider_event_id'], 'payment_webhook_method_event_unique');
            $table->index(['processing_status', 'created_at']);
        });

        Schema::create('ledger_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 160);
            $table->string('account_type', 24);
            $table->boolean('is_system')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('ledger_transactions', function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_number', 50)->unique();
            $table->string('source_type', 100);
            $table->unsignedBigInteger('source_id');
            $table->string('description', 255);
            $table->timestamp('posted_at');
            $table->timestamps();
            $table->unique(['source_type', 'source_id'], 'ledger_source_unique');
            $table->index('posted_at');
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ledger_transaction_id')->constrained('ledger_transactions')->cascadeOnDelete();
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->decimal('debit', 24, 9)->default(0);
            $table->decimal('credit', 24, 9)->default(0);
            $table->string('memo', 255)->nullable();
            $table->timestamps();
            $table->index(['ledger_account_id', 'currency_code']);
        });

        DB::table('ledger_accounts')->insertOrIgnore([
            ['code' => 'PAYMENT_CLEARING', 'name' => 'Payment processor clearing', 'account_type' => 'asset', 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'CUSTOMER_ORDER_LIABILITY', 'name' => 'Customer order funds held', 'account_type' => 'liability', 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('ledger_transactions');
        Schema::dropIfExists('ledger_accounts');
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('payment_methods');
    }
};
