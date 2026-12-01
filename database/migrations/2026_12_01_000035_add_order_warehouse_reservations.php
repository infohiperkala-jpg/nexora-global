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
            $table->unsignedBigInteger('reserved_quantity')->default(0)->after('quantity');
        });
        Schema::table('warehouse_stock_movements', function (Blueprint $table): void {
            $table->bigInteger('reserved_change')->default(0)->after('quantity_change');
            $table->unsignedBigInteger('reserved_before')->default(0)->after('quantity_before');
            $table->unsignedBigInteger('reserved_after')->default(0)->after('quantity_after');
        });
        Schema::create('order_item_warehouse_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('quantity');
            $table->string('status', 20)->default('reserved');
            $table->timestamp('reserved_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['order_item_id', 'warehouse_id'], 'order_item_warehouse_unique');
            $table->index(['warehouse_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_warehouse_allocations');
        Schema::table('warehouse_stock_movements', function (Blueprint $table): void {
            $table->dropColumn(['reserved_change', 'reserved_before', 'reserved_after']);
        });
        Schema::table('warehouse_stocks', function (Blueprint $table): void {
            $table->dropColumn('reserved_quantity');
        });
    }
};
