<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AccountingAccount;
use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use App\Models\InventoryAccountMapping;
use App\Models\InventoryAdjustmentRequest;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\VendorProfile;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Inventory\InventoryAdjustmentApprovalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryAdjustmentApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $user = User::create([
            'name' => 'Adjustment Vendor',
            'email' => 'adjustment-'.Str::lower(Str::random(8)).'@example.test',
            'password' => Hash::make('A-Strong-Test-Password-123'),
        ]);
        $profile = VendorProfile::create([
            'user_id' => $user->id,
            'business_name' => 'Adjustment Vendor Ltd',
            'verification_status' => 'approved',
        ]);
        $store = Store::create([
            'vendor_profile_id' => $profile->id,
            'name' => 'Adjustment Store',
            'slug' => 'adjustment-'.Str::lower(Str::random(8)),
            'status' => 'active',
        ]);
        $product = Product::create([
            'store_id' => $store->id,
            'name' => 'Adjustment Product',
            'slug' => 'adjustment-'.Str::lower(Str::random(8)),
            'product_type' => 'physical',
            'condition' => 'new',
            'stock_quantity' => 10,
            'track_inventory' => true,
            'status' => 'active',
            'visibility' => 'public',
            'published_at' => now(),
        ]);
        $warehouse = Warehouse::create([
            'store_id' => $store->id,
            'code' => 'ADJ-'.Str::upper(Str::random(5)),
            'name' => 'Adjustment Warehouse',
            'is_default' => true,
            'is_active' => true,
            'timezone' => 'UTC',
        ]);
        $year = AccountingFiscalYear::create([
            'code' => 'FY-ADJ-'.Str::upper(Str::random(5)),
            'name' => 'Adjustment Test Fiscal Year',
            'starts_on' => now()->startOfYear()->toDateString(),
            'ends_on' => now()->endOfYear()->toDateString(),
            'status' => 'open',
        ]);
        $period = AccountingPeriod::create([
            'fiscal_year_id' => $year->id,
            'code' => now()->format('Y-m'),
            'name' => now()->format('F Y'),
            'starts_on' => now()->startOfMonth()->toDateString(),
            'ends_on' => now()->endOfMonth()->toDateString(),
            'status' => 'open',
        ]);
        $inventoryAccount = AccountingAccount::create([
            'code' => 'ADJ-A-'.Str::upper(Str::random(5)), 'name' => 'Inventory Asset',
            'account_class' => 'asset', 'normal_balance' => 'debit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        $grniAccount = AccountingAccount::create([
            'code' => 'ADJ-L-'.Str::upper(Str::random(5)), 'name' => 'Goods Received Not Invoiced',
            'account_class' => 'liability', 'normal_balance' => 'credit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        $gainAccount = AccountingAccount::create([
            'code' => 'ADJ-R-'.Str::upper(Str::random(5)), 'name' => 'Inventory Count Gain',
            'account_class' => 'revenue', 'normal_balance' => 'credit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        $lossAccount = AccountingAccount::create([
            'code' => 'ADJ-E-'.Str::upper(Str::random(5)), 'name' => 'Inventory Count Loss',
            'account_class' => 'expense', 'normal_balance' => 'debit', 'level' => 1,
            'allows_posting' => true, 'is_active' => true,
        ]);
        InventoryAccountMapping::create([
            'store_id' => $store->id,
            'inventory_account_id' => $inventoryAccount->id,
            'grni_account_id' => $grniAccount->id,
            'adjustment_gain_account_id' => $gainAccount->id,
            'adjustment_loss_account_id' => $lossAccount->id,
        ]);
        $stock = WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'stock_key' => 'product:'.$product->id,
            'quantity' => 5,
            'reserved_quantity' => 1,
            'quarantined_quantity' => 1,
            'valuation_currency_code' => 'USD',
            'average_unit_cost' => '4.000000000',
            'inventory_value' => '20.000000000',
        ]);
        $request = InventoryAdjustmentRequest::create([
            'store_id' => $store->id,
            'warehouse_id' => $warehouse->id,
            'product_id' => $product->id,
            'expected_quantity' => 5,
            'requested_quantity' => 7,
            'reason' => 'Physical count verified against signed warehouse sheet.',
            'status' => 'pending',
            'requested_by' => $user->id,
        ]);

        return compact('user', 'store', 'product', 'warehouse', 'stock', 'request', 'period');
    }

    public function test_approval_updates_global_and_warehouse_balances_and_both_ledgers(): void
    {
        $data = $this->fixture();

        app(InventoryAdjustmentApprovalService::class)->approve($data['request'], $data['user']->id, 'Evidence reviewed.');

        $this->assertSame(12, (int) $data['product']->fresh()->stock_quantity);
        $this->assertSame(7, (int) $data['stock']->fresh()->quantity);
        $this->assertSame(1, (int) $data['stock']->fresh()->reserved_quantity);
        $this->assertSame(1, (int) $data['stock']->fresh()->quarantined_quantity);
        $this->assertSame('28.000000000', $data['stock']->fresh()->inventory_value);
        $this->assertSame('4.000000000', $data['stock']->fresh()->average_unit_cost);
        $journal = $data['request']->fresh()->accountingJournal;
        $this->assertNotNull($journal);
        $this->assertSame('draft', $journal->status);
        $this->assertSame(2, $journal->lines()->count());
        $this->assertEquals(8.0, (float) $journal->lines()->sum('base_debit'));
        $this->assertEquals(8.0, (float) $journal->lines()->sum('base_credit'));
        $this->assertDatabaseHas('inventory_adjustment_valuations', [
            'inventory_adjustment_request_id' => $data['request']->id,
            'quantity_before' => 5, 'quantity_after' => 7,
            'value_before' => '20.000000000', 'value_change' => '8.000000000',
            'value_after' => '28.000000000',
        ]);
        $this->assertSame('applied', $data['request']->fresh()->status);
        $this->assertDatabaseHas('warehouse_stock_movements', [
            'movement_type' => 'approved_adjustment',
            'quantity_change' => 2,
            'quantity_before' => 5,
            'quantity_after' => 7,
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'movement_type' => 'approved_adjustment',
            'quantity_change' => 2,
            'quantity_before' => 10,
            'quantity_after' => 12,
            'reference_id' => $data['request']->id,
        ]);
    }

    public function test_negative_adjustment_reduces_valuation_and_creates_balanced_loss_draft(): void
    {
        $data = $this->fixture();
        $data['request']->forceFill(['requested_quantity' => 3])->save();

        app(InventoryAdjustmentApprovalService::class)->approve($data['request'], $data['user']->id);

        $this->assertSame(8, (int) $data['product']->fresh()->stock_quantity);
        $this->assertSame(3, (int) $data['stock']->fresh()->quantity);
        $this->assertSame('12.000000000', $data['stock']->fresh()->inventory_value);
        $journal = $data['request']->fresh()->accountingJournal;
        $this->assertSame('draft', $journal->status);
        $lines = $journal->lines()->with('account')->get();
        $this->assertEquals(8.0, (float) $lines->sum('base_debit'));
        $this->assertEquals(8.0, (float) $lines->sum('base_credit'));
        $this->assertSame('expense', $lines->firstWhere('debit', '>', 0)?->account?->account_class);
        $this->assertSame('asset', $lines->firstWhere('credit', '>', 0)?->account?->account_class);
    }

    public function test_rejection_does_not_change_any_stock_balance(): void
    {
        $data = $this->fixture();

        app(InventoryAdjustmentApprovalService::class)->reject($data['request'], $data['user']->id, 'The evidence does not support the count.');

        $this->assertSame(10, (int) $data['product']->fresh()->stock_quantity);
        $this->assertSame(5, (int) $data['stock']->fresh()->quantity);
        $this->assertSame('rejected', $data['request']->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertDatabaseCount('warehouse_stock_movements', 0);
    }

    public function test_adjustment_is_blocked_when_physical_stock_changed_after_last_valuation(): void
    {
        $data = $this->fixture();
        $data['stock']->forceFill(['quantity' => 6])->save();
        $data['request']->forceFill(['expected_quantity' => 6, 'requested_quantity' => 7])->save();
        WarehouseStockMovement::create([
            'warehouse_id' => $data['warehouse']->id,
            'product_id' => $data['product']->id,
            'movement_type' => 'manual_adjustment',
            'quantity_change' => 1,
            'reserved_change' => 0,
            'quantity_before' => 5,
            'quantity_after' => 6,
            'reserved_before' => 1,
            'reserved_after' => 1,
            'quarantine_change' => 0,
            'quarantine_before' => 1,
            'quarantine_after' => 1,
            'actor_user_id' => $data['user']->id,
            'note' => 'Physical movement after valuation snapshot',
        ]);

        try {
            app(InventoryAdjustmentApprovalService::class)->approve($data['request'], $data['user']->id);
            $this->fail('Stale valuation must block accounting approval.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('valuation', $exception->errors());
        }

        $this->assertSame('pending', $data['request']->fresh()->status);
        $this->assertSame(6, (int) $data['stock']->fresh()->quantity);
        $this->assertDatabaseCount('inventory_adjustment_valuations', 0);
    }

    public function test_stale_stock_snapshot_cannot_be_approved(): void
    {
        $data = $this->fixture();
        $data['stock']->forceFill(['quantity' => 6])->save();

        try {
            app(InventoryAdjustmentApprovalService::class)->approve($data['request'], $data['user']->id);
            $this->fail('A stale request should not be applied.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('request', $exception->errors());
        }

        $this->assertSame(10, (int) $data['product']->fresh()->stock_quantity);
        $this->assertSame('pending', $data['request']->fresh()->status);
        $this->assertDatabaseCount('inventory_movements', 0);
    }
}
