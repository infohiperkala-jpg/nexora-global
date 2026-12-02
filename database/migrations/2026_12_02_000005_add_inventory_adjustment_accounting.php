<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_account_mappings', function (Blueprint $table): void {
            $table->foreignId('adjustment_gain_account_id')->nullable()->after('grni_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('adjustment_loss_account_id')->nullable()->after('adjustment_gain_account_id')->constrained('accounting_accounts')->restrictOnDelete();
        });

        Schema::table('inventory_adjustment_requests', function (Blueprint $table): void {
            $table->foreignId('accounting_journal_id')->nullable()->after('applied_at')->constrained('accounting_journals')->restrictOnDelete();
        });

        Schema::create('inventory_adjustment_valuations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_adjustment_request_id')->constrained('inventory_adjustment_requests', 'id', 'inv_adj_val_request_fk')->restrictOnDelete();
            $table->unique('inventory_adjustment_request_id', 'inv_adj_val_request_unique');
            $table->foreignId('warehouse_stock_id')->constrained('warehouse_stocks', 'id', 'inv_adj_val_stock_fk')->restrictOnDelete();
            $table->foreignId('accounting_journal_id')->constrained('accounting_journals', 'id', 'inv_adj_val_journal_fk')->restrictOnDelete();
            $table->unique('accounting_journal_id', 'inv_adj_val_journal_unique');
            $table->char('base_currency_code', 3);
            $table->decimal('average_unit_cost', 24, 9);
            $table->unsignedBigInteger('quantity_before');
            $table->unsignedBigInteger('quantity_after');
            $table->decimal('value_before', 24, 9);
            $table->decimal('value_change', 24, 9);
            $table->decimal('value_after', 24, 9);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_adjustment_valuations');
        Schema::table('inventory_adjustment_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('accounting_journal_id');
        });
        Schema::table('inventory_account_mappings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('adjustment_loss_account_id');
            $table->dropConstrainedForeignId('adjustment_gain_account_id');
        });
    }
};
