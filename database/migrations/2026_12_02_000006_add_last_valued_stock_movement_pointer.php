<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_stocks', function (Blueprint $table): void {
            $table->unsignedBigInteger('last_valued_movement_id')->nullable()->after('inventory_value');
        });
    }

    public function down(): void
    {
        Schema::table('warehouse_stocks', function (Blueprint $table): void {
            $table->dropColumn('last_valued_movement_id');
        });
    }
};
