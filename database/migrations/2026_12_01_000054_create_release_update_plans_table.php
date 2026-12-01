<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_update_plans', function (Blueprint $table): void {
            $table->id();
            $table->uuid('plan_uuid')->unique();
            $table->foreignId('release_upload_id')->constrained('release_uploads')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('prepared');
            $table->string('release_id', 80);
            $table->string('release_version', 64);
            $table->char('manifest_sha256', 64);
            $table->char('preview_sha256', 64);
            $table->json('summary');
            $table->json('preview');
            $table->timestamp('expires_at');
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('stale_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at'], 'release_update_plans_status_expiry_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_update_plans');
    }
};
