<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_cycle_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('reference', 50);
            $table->string('status', 20)->default('draft');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'reference']);
            $table->index(['store_id', 'status', 'created_at']);
        });

        Schema::create('warehouse_cycle_count_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cycle_count_id')->constrained('warehouse_cycle_counts')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->string('stock_key', 100);
            $table->unsignedBigInteger('expected_quantity');
            $table->unsignedBigInteger('counted_quantity');
            $table->bigInteger('variance')->default(0);
            $table->timestamps();
            $table->unique(['cycle_count_id', 'stock_key']);
            $table->index(['product_id', 'product_variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_cycle_count_lines');
        Schema::dropIfExists('warehouse_cycle_counts');
    }
};
