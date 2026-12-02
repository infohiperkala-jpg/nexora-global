<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\InventoryAccountMapping;
use App\Models\InventoryCostMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Accounting\JournalPostingService;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class InventoryCostOfGoodsSoldService
{
    public function __construct(private readonly JournalPostingService $journals)
    {
    }

    public function postShipmentCost(
        WarehouseStock $stock,
        WarehouseStockMovement $movement,
        Order $order,
        OrderItem $item,
        int $actorId
    ): AccountingJournal {
        return DB::transaction(function () use ($stock, $movement, $order, $item, $actorId): AccountingJournal {
            $lockedMovement = WarehouseStockMovement::query()->whereKey($movement->id)->lockForUpdate()->firstOrFail();
            if ($lockedMovement->movement_type !== 'order_shipped' || (int) $lockedMovement->quantity_change >= 0) {
                throw new RuntimeException('COGS can only be posted for a negative order shipment movement.');
            }

            $existingCost = DB::table('inventory_cost_movements')
                ->where('warehouse_stock_movement_id', $lockedMovement->id)
                ->first();
            if ($existingCost) {
                return AccountingJournal::query()->findOrFail($existingCost->accounting_journal_id);
            }

            $lockedStock = WarehouseStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
            if ((int) $lockedMovement->warehouse_id !== (int) $lockedStock->warehouse_id
                || (int) $lockedMovement->product_id !== (int) $lockedStock->product_id
                || (int) ($lockedMovement->product_variant_id ?? 0) !== (int) ($lockedStock->product_variant_id ?? 0)
                || (int) ($item->product_id ?? 0) !== (int) $lockedStock->product_id
                || (int) ($item->product_variant_id ?? 0) !== (int) ($lockedStock->product_variant_id ?? 0)) {
                throw new RuntimeException('Shipment movement, order item and warehouse stock do not identify the same product variant.');
            }

            $latestPriorMovementId = WarehouseStockMovement::query()
                ->where('warehouse_id', $lockedStock->warehouse_id)
                ->where('product_id', $lockedStock->product_id)
                ->when($lockedStock->product_variant_id === null,
                    fn ($query) => $query->whereNull('product_variant_id'),
                    fn ($query) => $query->where('product_variant_id', $lockedStock->product_variant_id))
                ->where('quantity_change', '<>', 0)
                ->where('id', '<', $lockedMovement->id)
                ->orderByDesc('id')
                ->value('id');
            if ((int) ($lockedStock->last_valued_movement_id ?? 0) !== (int) ($latestPriorMovementId ?? 0)) {
                throw ValidationException::withMessages(['valuation' => 'A prior physical warehouse movement has not been valued. Reconcile this stock row before shipping.']);
            }

            $quantity = abs((int) $lockedMovement->quantity_change);
            $quantityBefore = (int) $lockedMovement->quantity_before;
            $quantityAfter = (int) $lockedMovement->quantity_after;
            if ($quantity <= 0 || $quantityBefore - $quantity !== $quantityAfter || (int) $lockedStock->quantity !== $quantityAfter) {
                throw new RuntimeException('Shipment quantity snapshots do not match the locked warehouse stock row.');
            }

            $baseCurrency = strtoupper((string) $lockedStock->valuation_currency_code);
            $averageCost = DecimalAmount::normalize((string) $lockedStock->average_unit_cost, 9);
            $valueBefore = DecimalAmount::normalize((string) $lockedStock->inventory_value, 9);
            if ($baseCurrency === '' || DecimalAmount::compare($averageCost, '0') <= 0 || DecimalAmount::compare($valueBefore, '0') <= 0) {
                throw ValidationException::withMessages(['valuation' => 'This warehouse item has no valid opening or weighted-average cost basis. Shipment is blocked until its stock valuation is completed.']);
            }

            $expectedValueBefore = DecimalAmount::multiply($averageCost, (string) $quantityBefore, 9);
            $valuationDifference = DecimalAmount::compare($valueBefore, $expectedValueBefore) >= 0
                ? DecimalAmount::subtract($valueBefore, $expectedValueBefore, 9)
                : DecimalAmount::subtract($expectedValueBefore, $valueBefore, 9);
            $roundingTolerance = DecimalAmount::multiply('0.000000001', (string) max(1, $quantityBefore), 9);
            if (DecimalAmount::compare($valuationDifference, $roundingTolerance, 9) > 0) {
                throw ValidationException::withMessages(['valuation' => 'Warehouse inventory value and weighted-average unit cost are inconsistent. Reconcile this stock row before shipping.']);
            }

            $cost = DecimalAmount::multiply($averageCost, (string) $quantity, 9);
            if (DecimalAmount::compare($valueBefore, $cost) < 0) {
                throw ValidationException::withMessages(['valuation' => 'The shipment cost exceeds the remaining inventory value. Reconcile the warehouse valuation before shipping.']);
            }
            $valueAfter = DecimalAmount::subtract($valueBefore, $cost, 9);
            $averageAfter = $quantityAfter > 0
                ? DecimalAmount::divideByInteger($valueAfter, $quantityAfter, 9)
                : '0.000000000';

            $storeId = (int) $lockedStock->product()->value('store_id');
            if ($storeId <= 0 || (int) $item->store_id !== $storeId) {
                throw new RuntimeException('Warehouse stock and order item do not belong to the same seller store.');
            }

            $mapping = InventoryAccountMapping::query()->where('store_id', $storeId)
                ->with(['inventoryAccount', 'cogsAccount'])->lockForUpdate()->first();
            if (! $mapping || ! $mapping->cogsAccount || ! $mapping->inventoryAccount
                || ! $mapping->cogsAccount->is_active || ! $mapping->cogsAccount->allows_posting
                || ! $mapping->inventoryAccount->is_active || ! $mapping->inventoryAccount->allows_posting
                || ! in_array($mapping->cogsAccount->account_class, ['expense', 'cost'], true)
                || $mapping->inventoryAccount->account_class !== 'asset'
                || (int) $mapping->cogs_account_id === (int) $mapping->inventory_account_id) {
                throw ValidationException::withMessages(['accounting' => 'Map an active posting COGS expense/cost account and inventory asset account for this store before shipping warehouse stock.']);
            }

            $date = $lockedMovement->created_at?->toDateString() ?? now()->toDateString();
            $period = AccountingPeriod::query()
                ->where('status', 'open')
                ->whereDate('starts_on', '<=', $date)
                ->whereDate('ends_on', '>=', $date)
                ->with('fiscalYear')
                ->lockForUpdate()
                ->first();
            if (! $period || ! $period->fiscalYear || $period->fiscalYear->status !== 'open'
                || strtoupper((string) $period->fiscalYear->base_currency_code) !== $baseCurrency) {
                throw ValidationException::withMessages(['accounting' => 'An open accounting period with the same base currency as the warehouse valuation is required for shipment.']);
            }

            $existingJournal = AccountingJournal::query()
                ->where('source_type', 'inventory_cogs')
                ->where('source_id', $lockedMovement->id)
                ->first();
            if ($existingJournal) {
                throw new RuntimeException('A COGS journal already exists without its valuation movement record. Reconcile this shipment before retrying.');
            }

            $journal = $this->journals->createDraft([
                'fiscal_year_id' => $period->fiscal_year_id,
                'period_id' => $period->id,
                'journal_number' => 'COGS-'.$lockedMovement->id,
                'document_date' => $date,
                'accounting_date' => $date,
                'source_type' => 'inventory_cogs',
                'source_id' => $lockedMovement->id,
                'description' => 'Cost of goods sold for order '.$order->order_number.' / item '.$item->id,
                'created_by' => $actorId,
            ], [
                [
                    'account_id' => $mapping->cogs_account_id,
                    'currency_code' => $baseCurrency,
                    'debit' => $cost, 'credit' => '0',
                    'base_debit' => $cost, 'base_credit' => '0',
                    'exchange_rate' => '1',
                    'description' => 'COGS for order '.$order->order_number,
                ],
                [
                    'account_id' => $mapping->inventory_account_id,
                    'currency_code' => $baseCurrency,
                    'debit' => '0', 'credit' => $cost,
                    'base_debit' => '0', 'base_credit' => $cost,
                    'exchange_rate' => '1',
                    'description' => 'Inventory relief for order '.$order->order_number,
                ],
            ]);

            $posted = $this->journals->post($journal, $actorId);
            $lockedStock->forceFill([
                'inventory_value' => $valueAfter,
                'average_unit_cost' => $averageAfter,
                'last_valued_movement_id' => $lockedMovement->id,
            ])->save();

            InventoryCostMovement::query()->create([
                'warehouse_stock_movement_id' => $lockedMovement->id,
                'warehouse_stock_id' => $lockedStock->id,
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'accounting_journal_id' => $posted->id,
                'base_currency_code' => $baseCurrency,
                'quantity' => $quantity,
                'average_unit_cost' => $averageCost,
                'cost_of_goods_sold' => $cost,
                'quantity_before' => $quantityBefore,
                'quantity_after' => $quantityAfter,
                'value_before' => $valueBefore,
                'value_after' => $valueAfter,
            ]);

            return $posted;
        }, 3);
    }
}
