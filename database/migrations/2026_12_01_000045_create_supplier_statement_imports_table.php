<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_statement_imports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('supplier_id');
            $table->foreign('supplier_id', 'sup_stmt_import_supplier_fk')->references('id')->on('suppliers')->restrictOnDelete();
            $table->unsignedBigInteger('supplier_statement_id');
            $table->foreign('supplier_statement_id', 'sup_stmt_import_statement_fk')->references('id')->on('supplier_statements')->restrictOnDelete();
            $table->char('sha256', 64);
            $table->string('original_name', 255);
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('file_size');
            $table->string('storage_path', 500);
            $table->unsignedInteger('imported_rows');
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['supplier_id','sha256'], 'sup_stmt_import_supplier_hash_unique');
            $table->unique('supplier_statement_id', 'sup_stmt_import_statement_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_statement_imports');
    }
};
