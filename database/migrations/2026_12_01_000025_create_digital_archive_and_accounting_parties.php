<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('document_folders')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 160);
            $table->string('description', 500)->nullable();
            $table->string('access_scope', 20)->default('private');
            $table->timestamps();
            $table->index(['owner_user_id', 'parent_id', 'name'], 'document_folders_owner_parent_idx');
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('folder_id')->nullable()->constrained('document_folders')->nullOnDelete();
            $table->string('documentable_type', 60);
            $table->unsignedBigInteger('documentable_id');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 190);
            $table->string('original_name', 255);
            $table->string('storage_disk', 40)->default('local');
            $table->string('storage_path', 500)->unique();
            $table->string('mime_type', 120);
            $table->string('extension', 12);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->string('category', 60)->default('general');
            $table->text('description')->nullable();
            $table->date('document_date')->nullable();
            $table->string('visibility', 20)->default('private');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['documentable_type', 'documentable_id', 'created_at'], 'documents_entity_created_idx');
            $table->index(['category', 'document_date'], 'documents_category_date_idx');
            $table->index(['uploaded_by', 'created_at'], 'documents_uploader_created_idx');
        });

        Schema::table('accounting_journal_lines', function (Blueprint $table): void {
            $table->string('party_type', 24)->nullable();
            $table->unsignedBigInteger('party_id')->nullable();
            $table->index(['party_type', 'party_id', 'account_id'], 'acct_lines_party_account_idx');
        });
    }

    public function down(): void
    {
        Schema::table('accounting_journal_lines', function (Blueprint $table): void {
            $table->dropIndex('acct_lines_party_account_idx');
            $table->dropColumn(['party_type', 'party_id']);
        });
        Schema::dropIfExists('documents');
        Schema::dropIfExists('document_folders');
    }
};
