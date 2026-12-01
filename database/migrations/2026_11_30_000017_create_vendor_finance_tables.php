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
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->foreignId('vendor_profile_id')->nullable()->after('ledger_account_id')->constrained()->restrictOnDelete();
            $table->index(['vendor_profile_id', 'currency_code'], 'ledger_entries_vendor_currency_idx');
        });

        Schema::create('vendor_commission_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('scope_key', 80)->unique();
            $table->foreignId('vendor_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('commission_bps')->default(1000);
            $table->timestamp('effective_from')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vendor_profile_id', 'is_active', 'effective_from'], 'vendor_commission_lookup_idx');
        });

        Schema::create('vendor_withdrawal_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('request_number', 50)->unique();
            $table->foreignId('vendor_profile_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 24, 9);
            $table->char('currency_code', 3);
            $table->string('status', 24)->default('requested');
            $table->string('vendor_note', 500)->nullable();
            $table->string('admin_note', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('payout_reference', 190)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['vendor_profile_id', 'currency_code', 'status'], 'vendor_withdrawal_balance_idx');
            $table->index(['status', 'created_at'], 'vendor_withdrawal_review_idx');
        });

        DB::table('ledger_accounts')->insertOrIgnore([
            ['code' => 'VENDOR_PAYABLE', 'name' => 'Amounts payable to vendors', 'account_type' => 'liability', 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'VENDOR_WITHDRAWAL_PAYABLE', 'name' => 'Approved vendor withdrawals payable', 'account_type' => 'liability', 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['code' => 'PLATFORM_COMMISSION_REVENUE', 'name' => 'Platform commission revenue', 'account_type' => 'revenue', 'is_system' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('vendor_commission_rules')->insertOrIgnore([
            'scope_key' => 'platform',
            'commission_bps' => 1000,
            'effective_from' => now(),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_withdrawal_requests');
        Schema::dropIfExists('vendor_commission_rules');
        DB::table('ledger_accounts')->whereIn('code', ['VENDOR_PAYABLE', 'VENDOR_WITHDRAWAL_PAYABLE', 'PLATFORM_COMMISSION_REVENUE'])->delete();
        Schema::table('ledger_entries', function (Blueprint $table): void {
            $table->dropIndex('ledger_entries_vendor_currency_idx');
            $table->dropConstrainedForeignId('vendor_profile_id');
        });
    }
};
