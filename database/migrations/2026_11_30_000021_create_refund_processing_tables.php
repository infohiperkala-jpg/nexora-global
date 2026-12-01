<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refund_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_return_request_id')->constrained('order_return_requests')->restrictOnDelete();
            $table->foreignId('payment_attempt_id')->constrained('payment_attempts')->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->string('attempt_number', 50)->unique();
            $table->string('provider_reference', 190)->nullable();
            $table->string('status', 32)->default('created');
            $table->decimal('amount', 24, 9);
            $table->char('currency_code', 3);
            $table->string('idempotency_key', 64);
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('accounted_at')->nullable();
            $table->timestamps();
            $table->unique(['order_return_request_id', 'idempotency_key'], 'refund_return_idempotency_unique');
            $table->unique(['payment_method_id', 'provider_reference'], 'refund_method_reference_unique');
            $table->index(['order_return_request_id', 'status']);
            $table->index(['payment_attempt_id', 'status']);
        });

        Schema::create('refund_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_method_id')->constrained('payment_methods')->restrictOnDelete();
            $table->foreignId('refund_attempt_id')->nullable()->constrained('refund_attempts')->nullOnDelete();
            $table->string('provider_event_id', 190);
            $table->string('event_type', 100);
            $table->string('processing_status', 32)->default('received');
            $table->char('payload_hash', 64);
            $table->string('failure_reason', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['payment_method_id', 'provider_event_id'], 'refund_webhook_method_event_unique');
            $table->index(['processing_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_webhook_events');
        Schema::dropIfExists('refund_attempts');
    }
};
