<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refund_attempts', function (Blueprint $table): void {
            $table->foreignId('ledger_transaction_id')->nullable()->constrained('ledger_transactions')->restrictOnDelete();
            $table->unique('ledger_transaction_id', 'refund_attempts_ledger_transaction_unique');
            $table->decimal('vendor_component', 24, 9)->nullable();
            $table->decimal('commission_component', 24, 9)->nullable();
        });

        DB::table('ledger_accounts')->insertOrIgnore([
            ['code' => 'VENDOR_RECOVERY_RECEIVABLE', 'name' => 'Amounts recoverable from vendors', 'account_type' => 'asset', 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        DB::table('ledger_accounts')->where('code', 'VENDOR_RECOVERY_RECEIVABLE')->delete();
        Schema::table('refund_attempts', function (Blueprint $table): void {
            $table->dropUnique('refund_attempts_ledger_transaction_unique');
            $table->dropConstrainedForeignId('ledger_transaction_id');
            $table->dropColumn(['vendor_component', 'commission_component']);
        });
    }
};
