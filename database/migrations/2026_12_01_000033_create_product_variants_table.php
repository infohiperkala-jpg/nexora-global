<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('sku', 100);
            $table->string('name', 190);
            $table->json('options');
            $table->unsignedBigInteger('stock_quantity')->default(0);
            $table->decimal('price_adjustment', 20, 6)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['product_id', 'sku']);
            $table->index(['product_id', 'is_active']);
        });

        Schema::table('cart_items', function (Blueprint $table): void {
            $table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();
            $table->dropUnique('cart_items_cart_id_product_price_id_unique');
            $table->unique(['cart_id', 'product_price_id', 'product_variant_id'], 'cart_variant_price_unique');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();
            $table->string('variant_name', 190)->nullable()->after('product_name');
            $table->json('variant_options')->nullable()->after('variant_name');
        });

        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->foreignId('product_variant_id')->nullable()->after('product_id')->constrained('product_variants')->nullOnDelete();
            $table->index(['product_variant_id', 'created_at'], 'inventory_variant_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table): void {
            $table->dropIndex('inventory_variant_created_idx');
            $table->dropConstrainedForeignId('product_variant_id');
        });
        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('product_variant_id');
            $table->dropColumn(['variant_name', 'variant_options']);
        });
        Schema::table('cart_items', function (Blueprint $table): void {
            $table->dropUnique('cart_variant_price_unique');
            $table->dropConstrainedForeignId('product_variant_id');
            $table->unique(['cart_id', 'product_price_id']);
        });
        Schema::dropIfExists('product_variants');
    }
};
