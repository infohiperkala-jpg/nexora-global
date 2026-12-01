<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_database_backups', function (Blueprint $table): void {
            $table->id();
            $table->uuid('backup_uuid')->unique();
            $table->foreignId('release_update_plan_id')->unique()->constrained('release_update_plans')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('verified');
            $table->string('storage_path', 500);
            $table->char('archive_sha256', 64);
            $table->char('content_sha256', 64);
            $table->unsignedBigInteger('archive_bytes');
            $table->unsignedBigInteger('content_bytes');
            $table->unsignedInteger('table_count');
            $table->unsignedBigInteger('row_count');
            $table->json('manifest');
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->index(['status', 'verified_at'], 'release_db_backups_status_verified_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_database_backups');
    }
};
