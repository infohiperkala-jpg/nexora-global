<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\LedgerAccount;
use App\Models\Document;
use App\Models\Role;
use App\Models\PlatformCurrency;
use App\Models\LedgerTransaction;
use App\Models\User;
use App\Models\VendorCommissionRule;
use App\Models\VendorProfile;
use App\Models\VendorWithdrawalRequest;
use App\Services\VendorFinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class VendorFinanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_withdrawal_is_reserved_then_paid_through_balanced_ledger_transfers(): void
    {
        $vendor = $this->createVendorWithBalance('150.250000000');
        $service = app(VendorFinanceService::class);
        $request = $service->requestWithdrawal($vendor, '100.25', 'USD', 'Monthly payout');
        $this->assertSame('requested', $request->status);
        $this->assertSame('50.000000000', $service->availableBalance($vendor, 'USD'));
        $service->review($request, $this->adminId(), 'approve', 'Approved');
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('50.000000000', $service->balance($vendor, 'USD'));
        $service->markPaid($request, $this->adminId(), 'BANK-TRANSFER-2026-001');
        $this->assertSame('paid', $request->fresh()->status);
        $this->assertSame('BANK-TRANSFER-2026-001', $request->fresh()->payout_reference);
        $this->assertSame('50.000000000', $service->availableBalance($vendor, 'USD'));
        $this->assertDatabaseCount('ledger_transactions', 3);
    }


    public function test_vendor_can_attach_bank_evidence_to_withdrawal_request(): void
    {
        Storage::fake('local');
        $vendor = $this->createVendorWithBalance('150.000000000');
        $user = $vendor->user;
        $role = Role::query()->firstOrCreate(['slug' => 'vendor'], ['name' => 'Vendor']);
        $user->roles()->attach($role->id, ['assigned_at' => now()]);
        PlatformCurrency::query()->firstOrCreate(['code' => 'USD'], ['name' => 'US Dollar', 'symbol' => '
    {
        $vendor = $this->createVendorWithBalance('25.000000000');
        try {
            app(VendorFinanceService::class)->requestWithdrawal($vendor, '25.01', 'USD', null);
            $this->fail('An overdrawn withdrawal should be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('vendor_withdrawal_requests', 0);
        }
    }

    public function test_vendor_commission_override_takes_precedence_over_platform_default(): void
    {
        $vendor = $this->createVendorWithBalance('1.000000000');
        VendorCommissionRule::query()->where('scope_key', 'platform')->update(['commission_bps' => 1000, 'effective_from' => now()->subDay(), 'is_active' => true]);
        VendorCommissionRule::query()->create(['scope_key' => 'vendor:'.$vendor->id, 'vendor_profile_id' => $vendor->id, 'commission_bps' => 725, 'effective_from' => now()->subDay(), 'is_active' => true]);
        $this->assertSame(725, app(VendorFinanceService::class)->commissionBasisPoints($vendor));
    }

    private function createVendorWithBalance(string $amount): VendorProfile
    {
        $user = User::create(['name' => 'Finance Seller', 'email' => 'finance-seller-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $vendor = VendorProfile::create(['user_id' => $user->id, 'business_name' => 'Finance Seller Ltd', 'verification_status' => 'approved']);
        $accounts = [];
        foreach ([['VENDOR_PAYABLE', 'Amounts payable to vendors', 'liability'], ['VENDOR_WITHDRAWAL_PAYABLE', 'Approved vendor withdrawals payable', 'liability'], ['PAYMENT_CLEARING', 'Payment processor clearing', 'asset']] as [$code, $name, $type]) {
            $accounts[$code] = LedgerAccount::query()->firstOrCreate(['code' => $code], ['name' => $name, 'account_type' => $type, 'is_system' => true, 'is_active' => true]);
        }
        $ledger = LedgerTransaction::create(['transaction_number' => 'TEST-'.Str::upper(Str::random(12)), 'source_type' => 'test.vendor.earning', 'source_id' => $vendor->id, 'description' => 'Fixture opening vendor payable', 'posted_at' => now()]);
        $ledger->entries()->createMany([
            ['ledger_account_id' => $accounts['VENDOR_PAYABLE']->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => '0.000000000', 'credit' => $amount],
            ['ledger_account_id' => $accounts['PAYMENT_CLEARING']->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => $amount, 'credit' => '0.000000000'],
        ]);
        return $vendor;
    }

    private function adminId(): int
    {
        $admin = User::create(['name' => 'Finance Admin', 'email' => 'finance-admin-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        return (int) $admin->id;
    }
}
, 'decimal_places' => 2, 'is_active' => true]);

        $response = $this->actingAs($user)->post(route('vendor.finance.withdrawals.store'), [
            'amount' => '25.00',
            'currency_code' => 'USD',
            'vendor_note' => 'Please pay to registered bank account',
            'file' => UploadedFile::fake()->create('bank-details.pdf', 100, 'application/pdf'),
        ]);

        $response->assertRedirect();
        $withdrawal = VendorWithdrawalRequest::query()->where('vendor_profile_id', $vendor->id)->latest()->firstOrFail();
        $document = Document::query()->where('documentable_type', 'vendor_withdrawal')->where('documentable_id', $withdrawal->id)->firstOrFail();
        $this->assertSame('customer_shared', $document->visibility);
        $this->assertSame('vendor_withdrawal', $document->category);
        Storage::disk('local')->assertExists($document->storage_path);
    }

    public function test_vendor_cannot_request_more_than_ledger_available_balance(): void
    {
        $vendor = $this->createVendorWithBalance('25.000000000');
        try {
            app(VendorFinanceService::class)->requestWithdrawal($vendor, '25.01', 'USD', null);
            $this->fail('An overdrawn withdrawal should be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('vendor_withdrawal_requests', 0);
        }
    }

    public function test_vendor_commission_override_takes_precedence_over_platform_default(): void
    {
        $vendor = $this->createVendorWithBalance('1.000000000');
        VendorCommissionRule::query()->where('scope_key', 'platform')->update(['commission_bps' => 1000, 'effective_from' => now()->subDay(), 'is_active' => true]);
        VendorCommissionRule::query()->create(['scope_key' => 'vendor:'.$vendor->id, 'vendor_profile_id' => $vendor->id, 'commission_bps' => 725, 'effective_from' => now()->subDay(), 'is_active' => true]);
        $this->assertSame(725, app(VendorFinanceService::class)->commissionBasisPoints($vendor));
    }

    private function createVendorWithBalance(string $amount): VendorProfile
    {
        $user = User::create(['name' => 'Finance Seller', 'email' => 'finance-seller-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        $vendor = VendorProfile::create(['user_id' => $user->id, 'business_name' => 'Finance Seller Ltd', 'verification_status' => 'approved']);
        $accounts = [];
        foreach ([['VENDOR_PAYABLE', 'Amounts payable to vendors', 'liability'], ['VENDOR_WITHDRAWAL_PAYABLE', 'Approved vendor withdrawals payable', 'liability'], ['PAYMENT_CLEARING', 'Payment processor clearing', 'asset']] as [$code, $name, $type]) {
            $accounts[$code] = LedgerAccount::query()->firstOrCreate(['code' => $code], ['name' => $name, 'account_type' => $type, 'is_system' => true, 'is_active' => true]);
        }
        $ledger = LedgerTransaction::create(['transaction_number' => 'TEST-'.Str::upper(Str::random(12)), 'source_type' => 'test.vendor.earning', 'source_id' => $vendor->id, 'description' => 'Fixture opening vendor payable', 'posted_at' => now()]);
        $ledger->entries()->createMany([
            ['ledger_account_id' => $accounts['VENDOR_PAYABLE']->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => '0.000000000', 'credit' => $amount],
            ['ledger_account_id' => $accounts['PAYMENT_CLEARING']->id, 'vendor_profile_id' => $vendor->id, 'currency_code' => 'USD', 'debit' => $amount, 'credit' => '0.000000000'],
        ]);
        return $vendor;
    }

    private function adminId(): int
    {
        $admin = User::create(['name' => 'Finance Admin', 'email' => 'finance-admin-'.Str::random(8).'@example.test', 'password' => Hash::make('A-Strong-Test-Password-123')]);
        return (int) $admin->id;
    }
}
