<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('country_code', 2)->nullable();
            $table->string('legal_name', 190)->nullable();
            $table->string('tax_number', 100)->nullable();
            $table->text('registered_address')->nullable();
            $table->string('invoice_prefix', 24)->default('INV');
            $table->unsignedBigInteger('next_invoice_number')->default(1);
            $table->boolean('official_enabled')->default(false);
            $table->string('tax_regime_reference', 120)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('sales_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('document_type', 20);
            $table->string('status', 20)->default('draft');
            $table->string('invoice_number', 60)->nullable();
            $table->char('currency_code', 3);
            $table->string('buyer_name', 190);
            $table->string('buyer_email', 190)->nullable();
            $table->text('buyer_address')->nullable();
            $table->string('buyer_tax_number', 100)->nullable();
            $table->string('seller_legal_name', 190)->nullable();
            $table->string('seller_tax_number', 100)->nullable();
            $table->char('seller_country_code', 2)->nullable();
            $table->text('seller_address')->nullable();
            $table->decimal('subtotal', 24, 9)->default(0);
            $table->decimal('tax_total', 24, 9)->default(0);
            $table->decimal('grand_total', 24, 9)->default(0);
            $table->string('tax_status', 30)->default('not_configured');
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('valid_until')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'invoice_number'], 'sales_invoice_store_number_unique');
            $table->unique(['store_id', 'order_id', 'document_type'], 'sales_invoice_order_type_unique');
            $table->index(['store_id', 'status', 'issue_date']);
            $table->index(['customer_id', 'created_at']);
        });

        Schema::create('sales_invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_invoice_id')->constrained('sales_invoices')->cascadeOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->string('description', 190);
            $table->string('sku', 100)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 24, 9);
            $table->decimal('line_subtotal', 24, 9);
            $table->decimal('tax_rate', 12, 6)->nullable();
            $table->decimal('tax_amount', 24, 9)->default(0);
            $table->decimal('line_total', 24, 9);
            $table->string('tax_code', 80)->nullable();
            $table->timestamps();
            $table->index(['sales_invoice_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_invoice_lines');
        Schema::dropIfExists('sales_invoices');
        Schema::dropIfExists('invoice_profiles');
    }
};
