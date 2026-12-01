<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_connections', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('provider_code', 40);
            $table->string('name', 160);
            $table->text('base_url')->nullable();
            $table->string('api_version', 40)->nullable();
            $table->string('company_identifier', 120)->nullable();
            $table->string('status', 24)->default('not_configured');
            $table->text('credentials')->nullable();
            $table->json('settings')->nullable();
            $table->timestamp('last_verified_at')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->timestamps();
            $table->index(['provider_code', 'status']);
        });

        Schema::create('erp_entity_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('erp_connection_id')->constrained('erp_connections')->cascadeOnDelete();
            $table->string('entity_type', 60);
            $table->string('local_key', 160);
            $table->string('external_key', 190);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['erp_connection_id', 'entity_type', 'local_key'], 'erp_mapping_local_unique');
            $table->unique(['erp_connection_id', 'entity_type', 'external_key'], 'erp_mapping_external_unique');
            $table->index(['erp_connection_id', 'entity_type']);
        });

        Schema::create('erp_sync_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('erp_connection_id')->constrained('erp_connections')->restrictOnDelete();
            $table->string('operation', 60);
            $table->string('entity_type', 60);
            $table->string('local_key', 160);
            $table->string('idempotency_key', 160);
            $table->json('payload');
            $table->char('payload_sha256', 64);
            $table->string('status', 30)->default('queued');
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->string('external_reference', 190)->nullable();
            $table->json('response_summary')->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->string('last_error_message', 500)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['erp_connection_id', 'idempotency_key'], 'erp_job_idempotency_unique');
            $table->index(['erp_connection_id', 'status', 'created_at'], 'erp_job_queue_idx');
        });

        Schema::create('erp_sync_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('erp_sync_job_id')->constrained('erp_sync_jobs')->cascadeOnDelete();
            $table->string('event_code', 80);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['erp_sync_job_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_sync_logs');
        Schema::dropIfExists('erp_sync_jobs');
        Schema::dropIfExists('erp_entity_mappings');
        Schema::dropIfExists('erp_connections');
    }
};
