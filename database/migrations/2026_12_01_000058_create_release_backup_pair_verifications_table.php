<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_backup_pair_verifications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('verification_uuid')->unique();
            $table->foreignId('release_update_plan_id')->unique()->constrained('release_update_plans')->restrictOnDelete();
            $table->foreignId('file_backup_id')->constrained('release_backups')->restrictOnDelete();
            $table->foreignId('database_backup_id')->constrained('release_database_backups')->restrictOnDelete();
            $table->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $table->string('release_id', 80);
            $table->string('release_version', 64);
            $table->char('file_archive_sha256', 64);
            $table->unsignedBigInteger('file_archive_bytes');
            $table->char('database_archive_sha256', 64);
            $table->unsignedBigInteger('database_archive_bytes');
            $table->char('database_content_sha256', 64);
            $table->unsignedBigInteger('database_content_bytes');
            $table->char('verification_sha256', 64);
            $table->string('verifier_version', 24);
            $table->timestamp('verified_at');
            $table->timestamps();
            $table->unique(['id', 'release_update_plan_id'], 'release_pair_id_plan_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_backup_pair_verifications');
    }
};
