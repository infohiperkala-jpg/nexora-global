<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_cash_flow_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->unique()->constrained('accounting_accounts')->restrictOnDelete();
            $table->string('cash_flow_role', 20);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('cash_flow_role');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_cash_flow_mappings');
    }
};
