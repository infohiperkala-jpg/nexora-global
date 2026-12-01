<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_return_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('request_number', 50)->unique();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->string('reason_code', 40);
            $table->string('buyer_note', 500)->nullable();
            $table->string('status', 24)->default('requested');
            $table->string('admin_note', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'status', 'created_at'], 'return_order_status_idx');
            $table->index(['user_id', 'created_at'], 'return_user_created_idx');
            $table->index(['status', 'created_at'], 'return_review_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_requests');
    }
};
