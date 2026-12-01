<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workflow_definitions', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 160);
            $table->string('entity_type', 60);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['entity_type', 'is_active']);
        });

        Schema::create('workflow_statuses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_definition_id')->constrained()->cascadeOnDelete();
            $table->string('code', 80);
            $table->string('label', 120);
            $table->string('color', 24)->default('gray');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_initial')->default(false);
            $table->boolean('is_terminal')->default(false);
            $table->boolean('is_active')->default(true);
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->unique(['workflow_definition_id', 'code'], 'workflow_status_workflow_code_unique');
            $table->index(['workflow_definition_id', 'is_active', 'sort_order'], 'workflow_status_order_idx');
        });

        Schema::create('workflow_transitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_definition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_status_id')->constrained('workflow_statuses')->cascadeOnDelete();
            $table->foreignId('to_status_id')->constrained('workflow_statuses')->cascadeOnDelete();
            $table->string('label', 120)->nullable();
            $table->string('allowed_role', 80)->nullable();
            $table->boolean('requires_note')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['workflow_definition_id', 'from_status_id', 'to_status_id'], 'workflow_transition_path_unique');
            $table->index(['workflow_definition_id', 'is_active']);
        });

        Schema::create('workflow_instances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_definition_id')->constrained()->restrictOnDelete();
            $table->string('entity_type', 60);
            $table->unsignedBigInteger('entity_id');
            $table->foreignId('current_status_id')->constrained('workflow_statuses')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['workflow_definition_id', 'entity_type', 'entity_id'], 'workflow_instance_entity_unique');
            $table->index(['entity_type', 'entity_id']);
            $table->index(['current_status_id', 'updated_at']);
        });

        Schema::create('workflow_transition_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workflow_instance_id')->constrained()->restrictOnDelete();
            $table->foreignId('from_status_id')->nullable()->constrained('workflow_statuses')->restrictOnDelete();
            $table->foreignId('to_status_id')->constrained('workflow_statuses')->restrictOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('transition_label', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['workflow_instance_id', 'created_at'], 'workflow_log_instance_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workflow_transition_logs');
        Schema::dropIfExists('workflow_instances');
        Schema::dropIfExists('workflow_transitions');
        Schema::dropIfExists('workflow_statuses');
        Schema::dropIfExists('workflow_definitions');
    }
};
