<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained('bank_reconciliations')->restrictOnDelete();
            $table->string('original_filename', 255);
            $table->string('file_format', 8);
            $table->char('file_sha256', 64);
            $table->unsignedInteger('rows_seen')->default(0);
            $table->unsignedInteger('rows_imported')->default(0);
            $table->unsignedInteger('rows_duplicated')->default(0);
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['bank_reconciliation_id', 'created_at'], 'bank_statement_import_recon_created_idx');
        });

        Schema::table('bank_statement_lines', function (Blueprint $table): void {
            $table->foreignId('import_batch_id')->nullable()->after('bank_reconciliation_id')
                ->constrained('bank_statement_imports')->restrictOnDelete();
            $table->char('source_fingerprint', 64)->nullable()->after('signed_amount');
            $table->unique(['bank_reconciliation_id', 'source_fingerprint'], 'bank_statement_line_source_unique');
        });
    }

    public function down(): void
    {
        Schema::table('bank_statement_lines', function (Blueprint $table): void {
            $table->dropUnique('bank_statement_line_source_unique');
            $table->dropConstrainedForeignId('import_batch_id');
            $table->dropColumn('source_fingerprint');
        });
        Schema::dropIfExists('bank_statement_imports');
    }
};
