<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_fiscal_years', function (Blueprint $table): void {
            $table->char('base_currency_code', 3)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('accounting_fiscal_years', function (Blueprint $table): void {
            $table->dropColumn('base_currency_code');
        });
    }
};
