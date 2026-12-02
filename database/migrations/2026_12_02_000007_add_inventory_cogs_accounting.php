<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_account_mappings', function (Blueprint $table): void {
            $table->foreignId('cogs_account_id')->nullable()->after('adjustment_loss_account_id')->constrained('accounting_accounts')->restrictOnDelete();
        });

        Schema::create('inventory_cost_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_stock_movement_id')->unique('inv_cost_move_stock_movement_unique')->constrained('warehouse_stock_movements')->restrictOnDelete();
            $table->foreignId('warehouse_stock_id')->constrained('warehouse_stocks')->restrictOnDelete();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('accounting_journal_id')->unique('inv_cost_move_journal_unique')->constrained('accounting_journals')->restrictOnDelete();
            $table->char('base_currency_code', 3);
            $table->unsignedBigInteger('quantity');
            $table->decimal('average_unit_cost', 24, 9);
            $table->decimal('cost_of_goods_sold', 24, 9);
            $table->unsignedBigInteger('quantity_before');
            $table->unsignedBigInteger('quantity_after');
            $table->decimal('value_before', 24, 9);
            $table->decimal('value_after', 24, 9);
            $table->timestamps();
            $table->index(['order_id', 'order_item_id'], 'inv_cost_move_order_item_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_cost_movements');
        Schema::table('inventory_account_mappings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cogs_account_id');
        });
    }
};
