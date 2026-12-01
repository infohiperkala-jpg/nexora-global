<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('release_uploads', function (Blueprint $table): void {
            $table->string('extraction_path', 500)->nullable()->after('archive_path');
            $table->timestamp('extracted_at')->nullable()->after('verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('release_uploads', function (Blueprint $table): void {
            $table->dropColumn(['extraction_path', 'extracted_at']);
        });
    }
};
