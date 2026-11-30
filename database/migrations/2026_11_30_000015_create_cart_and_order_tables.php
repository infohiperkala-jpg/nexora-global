<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('carts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->char('currency_code', 3);
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['user_id', 'currency_code', 'status'], 'carts_user_currency_status_unique');
            $table->index(['user_id', 'status']);
        });

        Schema::create('cart_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_price_id')->constrained('product_prices')->cascadeOnDelete();
            $table->decimal('quantity', 14, 3)->default(1);
            $table->timestamps();
            $table->unique(['cart_id', 'product_price_id']);
            $table->index('product_id');
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('currency_code', 3);
            $table->string('status', 30)->default('pending_payment');
            $table->decimal('subtotal', 24, 9);
            $table->decimal('shipping_total', 20, 6)->default(0);
            $table->decimal('tax_total', 20, 6)->default(0);
            $table->decimal('grand_total', 24, 9);
            $table->string('idempotency_key', 64);
            $table->timestamp('placed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key'], 'orders_user_idempotency_unique');
            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('store_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name', 190);
            $table->string('sku', 100)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 20, 6);
            $table->decimal('line_total', 24, 9);
            $table->boolean('inventory_reserved')->default(false);
            $table->char('currency_code', 3);
            $table->timestamps();
            $table->index(['order_id', 'store_id']);
        });

        Schema::create('order_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('cart_items');
        Schema::dropIfExists('carts');
    }
};
