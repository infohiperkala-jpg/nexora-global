<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_stocks', function (Blueprint $table): void {
            $table->unsignedBigInteger('quarantined_quantity')->default(0)->after('reserved_quantity');
        });
        Schema::table('warehouse_stock_movements', function (Blueprint $table): void {
            $table->bigInteger('quarantine_change')->default(0)->after('reserved_change');
            $table->unsignedBigInteger('quarantine_before')->default(0)->after('reserved_after');
            $table->unsignedBigInteger('quarantine_after')->default(0)->after('quarantine_before');
        });
        Schema::table('order_return_requests', function (Blueprint $table): void {
            $table->string('inventory_disposition', 24)->nullable()->after('received_at');
            $table->foreignId('inventory_warehouse_id')->nullable()->after('inventory_disposition')->constrained('warehouses')->nullOnDelete();
            $table->timestamp('inventory_processed_at')->nullable()->after('inventory_warehouse_id');
            $table->string('inventory_note', 500)->nullable()->after('inventory_processed_at');
        });
    }

    public function down(): void
    {
        Schema::table('order_return_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inventory_warehouse_id');
            $table->dropColumn(['inventory_disposition', 'inventory_processed_at', 'inventory_note']);
        });
        Schema::table('warehouse_stock_movements', function (Blueprint $table): void {
            $table->dropColumn(['quarantine_change', 'quarantine_before', 'quarantine_after']);
        });
        Schema::table('warehouse_stocks', function (Blueprint $table): void {
            $table->dropColumn('quarantined_quantity');
        });
    }
};
