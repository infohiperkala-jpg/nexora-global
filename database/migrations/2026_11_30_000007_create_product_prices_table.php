<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->char('currency_code', 3);
            $table->decimal('amount', 20, 6);
            $table->decimal('compare_at_amount', 20, 6)->nullable();
            $table->decimal('minimum_order_quantity', 14, 3)->default(1);
            $table->decimal('quantity_step', 14, 3)->default(1);
            $table->unsignedInteger('min_lead_time_days')->nullable();
            $table->unsignedInteger('max_lead_time_days')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['product_id', 'currency_code']);
            $table->index(['currency_code', 'amount']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_prices');
    }
};
