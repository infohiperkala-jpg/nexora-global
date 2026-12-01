<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_fulfillments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->string('status', 24)->default('awaiting_shipment');
            $table->string('carrier_name', 120)->nullable();
            $table->string('tracking_code', 190)->nullable();
            $table->string('shipment_note', 500)->nullable();
            $table->string('delivery_note', 500)->nullable();
            $table->foreignId('shipped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->unique(['order_id', 'store_id'], 'vendor_fulfillment_order_store_unique');
            $table->index(['store_id', 'status', 'created_at'], 'vendor_fulfillment_store_status_idx');
            $table->index(['status', 'delivered_at'], 'vendor_fulfillment_delivery_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_fulfillments');
    }
};
