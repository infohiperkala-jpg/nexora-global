<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_account_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('grni_account_id')->constrained('accounting_accounts')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['inventory_account_id', 'grni_account_id'], 'inv_acct_map_accounts_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_account_mappings');
    }
};
