<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\AccountingAccount;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\InventoryAccountMapping;
use App\Models\InventoryAdjustmentRequest;
use App\Models\InventoryAdjustmentValuation;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Accounting\JournalPostingService;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryAdjustmentApprovalService
{
    public function approve(InventoryAdjustmentRequest $request, int $reviewerId, ?string $reviewNote = null): void
    {
        DB::transaction(function () use ($request, $reviewerId, $reviewNote): void {
            $lockedRequest = InventoryAdjustmentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($lockedRequest->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'Only pending adjustment requests can be approved.']);
            }

            $warehouse = Warehouse::query()->whereKey($lockedRequest->warehouse_id)->lockForUpdate()->firstOrFail();
            $product = Product::query()->whereKey($lockedRequest->product_id)->lockForUpdate()->firstOrFail();
            if ((int) $product->store_id !== (int) $lockedRequest->store_id || (int) $warehouse->store_id !== (int) $lockedRequest->store_id) {
                throw ValidationException::withMessages(['request' => 'The request no longer matches its store, product and warehouse.']);
            }

            $variant = null;
            if ($lockedRequest->product_variant_id) {
                $variant = ProductVariant::query()->where('product_id', $product->id)->whereKey($lockedRequest->product_variant_id)->lockForUpdate()->firstOrFail();
            } elseif ($product->variants()->exists()) {
                throw ValidationException::withMessages(['request' => 'A variant must be selected for this product.']);
            }

            $stockKey = $variant ? 'variant:'.$variant->id : 'product:'.$product->id;
            $stock = WarehouseStock::query()->where('warehouse_id', $warehouse->id)->where('stock_key', $stockKey)->lockForUpdate()->firstOrFail();
            $latestPhysicalMovementId = WarehouseStockMovement::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('product_id', $product->id)
                ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                ->where('quantity_change', '!=', 0)
                ->max('id');
            if ($latestPhysicalMovementId && (int) ($stock->last_valued_movement_id ?? 0) < (int) $latestPhysicalMovementId) {
                throw ValidationException::withMessages(['valuation' => 'Physical stock movements occurred after the last cost valuation. Reconcile weighted-average valuation before approving this adjustment.']);
            }
            $before = (int) $stock->quantity;
            $reserved = (int) $stock->reserved_quantity;
            $quarantined = (int) $stock->quarantined_quantity;

            if ($before !== (int) $lockedRequest->expected_quantity) {
                throw ValidationException::withMessages(['request' => 'Warehouse stock changed after this request was submitted. Reject it and ask the vendor to submit a fresh count.']);
            }
            $target = (int) $lockedRequest->requested_quantity;
            if ($target === $before) {
                throw ValidationException::withMessages(['request' => 'The requested quantity matches the current warehouse quantity.']);
            }
            if ($target < $reserved + $quarantined) {
                throw ValidationException::withMessages(['request' => 'Requested quantity cannot be lower than reserved plus quarantined stock.']);
            }

            $change = $target - $before;
            $mapping = InventoryAccountMapping::query()->where('store_id', $lockedRequest->store_id)->first();
            if (! $mapping) {
                throw ValidationException::withMessages(['accounting' => 'Configure inventory and adjustment gain/loss accounts for this store before approving a stock adjustment.']);
            }
            $inventoryAccount = AccountingAccount::query()->whereKey($mapping->inventory_account_id)->where('is_active', true)->where('allows_posting', true)->first();
            $counterAccountId = $change > 0 ? $mapping->adjustment_gain_account_id : $mapping->adjustment_loss_account_id;
            $counterAccount = $counterAccountId
                ? AccountingAccount::query()->whereKey($counterAccountId)->where('is_active', true)->where('allows_posting', true)->first()
                : null;
            if (! $inventoryAccount || $inventoryAccount->account_class !== 'asset' || ! $counterAccount
                || ($change > 0 && $counterAccount->account_class !== 'revenue')
                || ($change < 0 && $counterAccount->account_class !== 'expense')) {
                throw ValidationException::withMessages(['accounting' => 'The store needs active posting accounts: inventory asset, adjustment gain revenue and adjustment loss expense.']);
            }

            $currency = strtoupper((string) $stock->valuation_currency_code);
            $unitCost = DecimalAmount::normalize((string) ($stock->average_unit_cost ?? '0'));
            if ($currency === '' || DecimalAmount::compare($unitCost, '0') <= 0) {
                throw ValidationException::withMessages(['valuation' => 'This warehouse balance has no valid weighted-average cost basis. Complete opening inventory valuation before adjusting it.']);
            }

            $accountingDate = now()->toDateString();
            $period = AccountingPeriod::query()
                ->where('status', 'open')
                ->whereDate('starts_on', '<=', $accountingDate)
                ->whereDate('ends_on', '>=', $accountingDate)
                ->with('fiscalYear')
                ->lockForUpdate()
                ->first();
            if (! $period || ! $period->fiscalYear || $period->fiscalYear->status !== 'open') {
                throw ValidationException::withMessages(['accounting' => 'There is no open accounting period for today. Open the correct fiscal period before approving this adjustment.']);
            }
            if ($period->fiscalYear->base_currency_code && $period->fiscalYear->base_currency_code !== $currency) {
                throw ValidationException::withMessages(['valuation' => 'The warehouse valuation currency does not match the fiscal year base currency.']);
            }

            $valueBefore = DecimalAmount::normalize((string) ($stock->inventory_value ?? '0'));
            $valueChange = DecimalAmount::multiply($unitCost, (string) abs($change));
            if ($change < 0 && DecimalAmount::compare($valueBefore, $valueChange) < 0) {
                throw ValidationException::withMessages(['valuation' => 'The adjustment would reduce inventory value below zero. Reconcile the warehouse valuation first.']);
            }
            $valueAfter = $change > 0
                ? DecimalAmount::add($valueBefore, $valueChange)
                : DecimalAmount::subtract($valueBefore, $valueChange);
            $averageAfter = $target > 0 ? DecimalAmount::divideByInteger($valueAfter, $target) : '0.000000000';

            if ($variant) {
                $globalBefore = (int) $variant->stock_quantity;
                $globalAfter = $globalBefore + $change;
                $parentAfter = (int) $product->stock_quantity + $change;
                if ($globalAfter < 0 || $parentAfter < 0) {
                    throw ValidationException::withMessages(['request' => 'This adjustment would make global stock negative.']);
                }
                $variant->forceFill(['stock_quantity' => $globalAfter])->save();
                $product->forceFill(['stock_quantity' => $parentAfter])->save();
            } else {
                $globalBefore = (int) $product->stock_quantity;
                $globalAfter = $globalBefore + $change;
                if ($globalAfter < 0) {
                    throw ValidationException::withMessages(['request' => 'This adjustment would make global stock negative.']);
                }
                $product->forceFill(['stock_quantity' => $globalAfter])->save();
            }

            $stock->forceFill([
                'quantity' => $target,
                'inventory_value' => $valueAfter,
                'average_unit_cost' => $averageAfter,
            ])->save();

            $amount = $valueChange;
            $journalNumber = 'IA-'.$lockedRequest->id;
            $journal = app(JournalPostingService::class)->createDraft([
                'period_id' => $period->id,
                'journal_number' => $journalNumber,
                'document_date' => $accountingDate,
                'accounting_date' => $accountingDate,
                'source_type' => InventoryAdjustmentRequest::class,
                'source_id' => $lockedRequest->id,
                'description' => 'Inventory adjustment #'.$lockedRequest->id.' · '.$product->name,
                'created_by' => $reviewerId,
            ], $change > 0 ? [
                [
                    'account_id' => $inventoryAccount->id, 'currency_code' => $currency,
                    'debit' => $amount, 'credit' => '0', 'base_debit' => $amount, 'base_credit' => '0',
                    'exchange_rate' => '1', 'description' => 'Increase inventory value from approved count',
                ],
                [
                    'account_id' => $counterAccount->id, 'currency_code' => $currency,
                    'debit' => '0', 'credit' => $amount, 'base_debit' => '0', 'base_credit' => $amount,
                    'exchange_rate' => '1', 'description' => 'Inventory count gain',
                ],
            ] : [
                [
                    'account_id' => $counterAccount->id, 'currency_code' => $currency,
                    'debit' => $amount, 'credit' => '0', 'base_debit' => $amount, 'base_credit' => '0',
                    'exchange_rate' => '1', 'description' => 'Inventory count loss',
                ],
                [
                    'account_id' => $inventoryAccount->id, 'currency_code' => $currency,
                    'debit' => '0', 'credit' => $amount, 'base_debit' => '0', 'base_credit' => $amount,
                    'exchange_rate' => '1', 'description' => 'Decrease inventory value from approved count',
                ],
            ]);

            $warehouseMovement = WarehouseStockMovement::query()->create([
                'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
                'product_variant_id' => $variant?->id, 'movement_type' => 'approved_adjustment',
                'quantity_change' => $change, 'reserved_change' => 0, 'quarantine_change' => 0,
                'quantity_before' => $before, 'quantity_after' => $target,
                'reserved_before' => $reserved, 'reserved_after' => $reserved,
                'quarantine_before' => $quarantined, 'quarantine_after' => $quarantined,
                'actor_user_id' => $reviewerId,
                'note' => 'Approved adjustment request #'.$lockedRequest->id.': '.mb_substr($lockedRequest->reason, 0, 170),
            ]);

            $stock->forceFill(['last_valued_movement_id' => $warehouseMovement->id])->save();

            InventoryMovement::query()->create([
                'product_id' => $product->id, 'product_variant_id' => $variant?->id,
                'movement_type' => 'approved_adjustment', 'quantity_change' => $change,
                'quantity_before' => $globalBefore, 'quantity_after' => $globalAfter,
                'reference_type' => InventoryAdjustmentRequest::class, 'reference_id' => $lockedRequest->id,
                'actor_user_id' => $reviewerId, 'note' => 'Approved warehouse adjustment request #'.$lockedRequest->id.'.',
            ]);

            InventoryAdjustmentValuation::query()->create([
                'inventory_adjustment_request_id' => $lockedRequest->id,
                'warehouse_stock_id' => $stock->id,
                'accounting_journal_id' => $journal->id,
                'base_currency_code' => $currency,
                'average_unit_cost' => $unitCost,
                'quantity_before' => $before,
                'quantity_after' => $target,
                'value_before' => $valueBefore,
                'value_change' => $valueChange,
                'value_after' => $valueAfter,
            ]);

            $lockedRequest->forceFill([
                'status' => 'applied', 'reviewed_by' => $reviewerId,
                'review_note' => $reviewNote, 'reviewed_at' => now(),
                'applied_at' => now(), 'accounting_journal_id' => $journal->id,
            ])->save();
        }, 3);
    }

    public function reject(InventoryAdjustmentRequest $request, int $reviewerId, string $reviewNote): void
    {
        DB::transaction(function () use ($request, $reviewerId, $reviewNote): void {
            $locked = InventoryAdjustmentRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['request' => 'Only pending adjustment requests can be rejected.']);
            }
            $locked->forceFill([
                'status' => 'rejected', 'reviewed_by' => $reviewerId,
                'review_note' => $reviewNote, 'reviewed_at' => now(),
            ])->save();
        }, 3);
    }
}
