<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 190);
            $table->string('slug', 210);
            $table->string('sku', 100)->nullable();
            $table->string('product_type', 24)->default('physical');
            $table->string('condition', 24)->default('new');
            $table->text('short_description')->nullable();
            $table->longText('description')->nullable();
            $table->json('attributes')->nullable();
            $table->unsignedBigInteger('stock_quantity')->default(0);
            $table->boolean('track_inventory')->default(true);
            $table->string('status', 24)->default('draft')->index();
            $table->string('visibility', 24)->default('public');
            $table->decimal('weight_kg', 12, 4)->nullable();
            $table->string('meta_title', 190)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'slug']);
            $table->unique(['store_id', 'sku']);
            $table->index(['status', 'visibility', 'published_at']);
            $table->index(['category_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
