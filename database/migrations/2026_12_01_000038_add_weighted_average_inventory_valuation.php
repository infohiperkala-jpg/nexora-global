<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->char('base_currency_code', 3)->nullable()->after('currency_code');
            $table->decimal('exchange_rate_to_base', 24, 12)->nullable()->after('base_currency_code');
        });

        Schema::table('warehouse_stocks', function (Blueprint $table): void {
            $table->char('valuation_currency_code', 3)->nullable()->after('reserved_quantity');
            $table->decimal('average_unit_cost', 24, 9)->default(0)->after('valuation_currency_code');
            $table->decimal('inventory_value', 24, 9)->default(0)->after('average_unit_cost');
        });

        Schema::table('purchase_receipt_lines', function (Blueprint $table): void {
            $table->char('currency_code', 3)->nullable()->after('received_quantity');
            $table->decimal('unit_cost', 24, 9)->nullable()->after('currency_code');
            $table->decimal('exchange_rate_to_base', 24, 12)->nullable()->after('unit_cost');
            $table->decimal('base_unit_cost', 24, 9)->nullable()->after('exchange_rate_to_base');
            $table->decimal('base_line_value', 24, 9)->nullable()->after('base_unit_cost');
        });

        Schema::create('inventory_valuation_layers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_stock_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('purchase_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_receipt_line_id')->constrained()->restrictOnDelete();
            $table->string('movement_type', 30);
            $table->unsignedBigInteger('quantity');
            $table->char('currency_code', 3);
            $table->decimal('transaction_unit_cost', 24, 9);
            $table->decimal('exchange_rate_to_base', 24, 12);
            $table->char('base_currency_code', 3);
            $table->decimal('base_unit_cost', 24, 9);
            $table->decimal('base_total_cost', 24, 9);
            $table->unsignedBigInteger('quantity_before');
            $table->unsignedBigInteger('quantity_after');
            $table->decimal('value_before', 24, 9);
            $table->decimal('value_after', 24, 9);
            $table->decimal('average_unit_cost_after', 24, 9);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique('purchase_receipt_line_id', 'inventory_valuation_receipt_line_unique');
            $table->index(['warehouse_id', 'product_id', 'product_variant_id'], 'inv_valuation_wh_product_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_valuation_layers');
        Schema::table('purchase_receipt_lines', function (Blueprint $table): void {
            $table->dropColumn(['currency_code', 'unit_cost', 'exchange_rate_to_base', 'base_unit_cost', 'base_line_value']);
        });
        Schema::table('warehouse_stocks', function (Blueprint $table): void {
            $table->dropColumn(['valuation_currency_code', 'average_unit_cost', 'inventory_value']);
        });
        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropColumn(['base_currency_code', 'exchange_rate_to_base']);
        });
    }
};
