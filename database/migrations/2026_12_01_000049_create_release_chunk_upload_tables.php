<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('release_uploads', function (Blueprint $table): void {
            $table->id();
            $table->uuid('upload_uuid')->unique();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('status', 24)->default('uploading');
            $table->string('original_name', 255);
            $table->unsignedBigInteger('total_bytes');
            $table->unsignedInteger('chunk_bytes');
            $table->unsignedInteger('chunk_count');
            $table->unsignedInteger('received_chunks')->default(0);
            $table->unsignedBigInteger('received_bytes')->default(0);
            $table->char('expected_sha256', 64);
            $table->string('archive_path', 500)->nullable();
            $table->json('verified_manifest')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at'], 'release_uploads_status_expiry_idx');
        });

        Schema::create('release_upload_chunks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('release_upload_id')->constrained('release_uploads')->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->unsignedInteger('chunk_bytes');
            $table->char('sha256', 64);
            $table->string('storage_path', 500);
            $table->timestamps();
            $table->unique(['release_upload_id', 'chunk_index'], 'release_upload_chunks_index_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('release_upload_chunks');
        Schema::dropIfExists('release_uploads');
    }
};
