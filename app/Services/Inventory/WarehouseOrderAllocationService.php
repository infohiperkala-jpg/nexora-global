<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemWarehouseAllocation;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Accounting\InventoryCostOfGoodsSoldService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WarehouseOrderAllocationService
{
    public function __construct(private readonly InventoryCostOfGoodsSoldService $cogs) {}

    public function reserve(OrderItem $item, int $actorId): void
    {
        DB::transaction(function () use ($item, $actorId): void {
            $lockedItem = OrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if (! $lockedItem->inventory_reserved || ! $lockedItem->store_id || ! $lockedItem->product_id) {
                return;
            }
            if (OrderItemWarehouseAllocation::query()->where('order_item_id', $lockedItem->id)->exists()) {
                return;
            }
            $warehouses = Warehouse::query()->where('store_id', $lockedItem->store_id)->where('is_active', true)->exists();
            if (! $warehouses) {
                return; // Legacy stores without warehouse setup continue using the global inventory ledger.
            }
            $stockKey = $lockedItem->product_variant_id ? 'variant:'.$lockedItem->product_variant_id : 'product:'.$lockedItem->product_id;
            $remaining = (int) $lockedItem->quantity;
            $stocks = WarehouseStock::query()
                ->select('warehouse_stocks.*')
                ->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
                ->where('warehouse_stocks.stock_key', $stockKey)
                ->where('warehouses.store_id', $lockedItem->store_id)
                ->where('warehouses.is_active', true)
                ->orderByDesc('warehouses.is_default')
                ->orderBy('warehouse_stocks.warehouse_id')
                ->lockForUpdate()
                ->get();
            foreach ($stocks as $stock) {
                $available = (int) $stock->quantity - (int) $stock->reserved_quantity - (int) $stock->quarantined_quantity;
                if ($available <= 0) {
                    continue;
                }
                $take = min($available, $remaining);
                $beforeReserved = (int) $stock->reserved_quantity;
                $beforeQuarantined = (int) $stock->quarantined_quantity;
                $stock->reserved_quantity = $beforeReserved + $take;
                $stock->save();
                OrderItemWarehouseAllocation::query()->create([
                    'order_item_id' => $lockedItem->id,
                    'warehouse_id' => $stock->warehouse_id,
                    'quantity' => $take,
                    'status' => 'reserved',
                    'reserved_at' => now(),
                ]);
                WarehouseStockMovement::query()->create([
                    'warehouse_id' => $stock->warehouse_id,
                    'product_id' => $lockedItem->product_id,
                    'product_variant_id' => $lockedItem->product_variant_id,
                    'movement_type' => 'order_reserved',
                    'quantity_change' => 0,
                    'reserved_change' => $take,
                    'quantity_before' => (int) $stock->quantity,
                    'quantity_after' => (int) $stock->quantity,
                    'reserved_before' => $beforeReserved,
                    'reserved_after' => (int) $stock->reserved_quantity,
                    'quarantine_change' => 0, 'quarantine_before' => $beforeQuarantined, 'quarantine_after' => $beforeQuarantined,
                    'actor_user_id' => $actorId,
                    'note' => 'Warehouse stock reserved for order item '.$lockedItem->id.'.',
                ]);
                $remaining -= $take;
                if ($remaining === 0) {
                    break;
                }
            }
            if ($remaining > 0) {
                throw ValidationException::withMessages(['inventory' => 'Warehouse stock allocation is insufficient for '.$lockedItem->product_name.'. Reconcile warehouse balances before checkout.']);
            }
        }, 3);
    }

    public function releaseForOrderItem(OrderItem $item, int $actorId): void
    {
        DB::transaction(function () use ($item, $actorId): void {
            $allocations = OrderItemWarehouseAllocation::query()->where('order_item_id', $item->id)->where('status', 'reserved')->orderBy('warehouse_id')->lockForUpdate()->get();
            foreach ($allocations as $allocation) {
                $stock = WarehouseStock::query()->where('warehouse_id', $allocation->warehouse_id)
                    ->where('stock_key', $item->product_variant_id ? 'variant:'.$item->product_variant_id : 'product:'.$item->product_id)
                    ->lockForUpdate()->firstOrFail();
                $before = (int) $stock->reserved_quantity;
                $beforeQuarantined = (int) $stock->quarantined_quantity;
                if ($before < $allocation->quantity) {
                    throw new \RuntimeException('Warehouse reserved quantity is inconsistent with its allocation record.');
                }
                $stock->reserved_quantity = $before - $allocation->quantity;
                $stock->save();
                WarehouseStockMovement::query()->create([
                    'warehouse_id' => $stock->warehouse_id, 'product_id' => $item->product_id,
                    'product_variant_id' => $item->product_variant_id, 'movement_type' => 'reservation_released',
                    'quantity_change' => 0, 'reserved_change' => -$allocation->quantity,
                    'quantity_before' => (int) $stock->quantity, 'quantity_after' => (int) $stock->quantity,
                    'reserved_before' => $before, 'reserved_after' => (int) $stock->reserved_quantity,
                    'quarantine_change' => 0, 'quarantine_before' => $beforeQuarantined, 'quarantine_after' => $beforeQuarantined,
                    'actor_user_id' => $actorId, 'note' => 'Warehouse reservation released for cancelled order item '.$item->id.'.',
                ]);
                $allocation->update(['status' => 'released', 'released_at' => now()]);
            }
        }, 3);
    }

    public function shipForFulfillment(int $orderId, int $storeId, int $actorId): void
    {
        DB::transaction(function () use ($orderId, $storeId, $actorId): void {
            $items = OrderItem::query()->where('order_id', $orderId)->where('store_id', $storeId)->orderBy('id')->lockForUpdate()->get();
            foreach ($items as $item) {
                $allocations = OrderItemWarehouseAllocation::query()->where('order_item_id', $item->id)->where('status', 'reserved')->orderBy('warehouse_id')->lockForUpdate()->get();
                foreach ($allocations as $allocation) {
                    $stockKey = $item->product_variant_id ? 'variant:'.$item->product_variant_id : 'product:'.$item->product_id;
                    $stock = WarehouseStock::query()->where('warehouse_id', $allocation->warehouse_id)->where('stock_key', $stockKey)->lockForUpdate()->firstOrFail();
                    $beforeQuantity = (int) $stock->quantity;
                    $beforeReserved = (int) $stock->reserved_quantity;
                    $beforeQuarantined = (int) $stock->quarantined_quantity;
                    if ($beforeQuantity < $allocation->quantity || $beforeReserved < $allocation->quantity) {
                        throw new \RuntimeException('Warehouse on-hand or reserved quantity is insufficient to ship this order item.');
                    }
                    $stock->quantity = $beforeQuantity - $allocation->quantity;
                    $stock->reserved_quantity = $beforeReserved - $allocation->quantity;
                    $stock->save();
                    $movement = WarehouseStockMovement::query()->create([
                        'warehouse_id' => $stock->warehouse_id, 'product_id' => $item->product_id,
                        'product_variant_id' => $item->product_variant_id, 'movement_type' => 'order_shipped',
                        'quantity_change' => -$allocation->quantity, 'reserved_change' => -$allocation->quantity,
                        'quantity_before' => $beforeQuantity, 'quantity_after' => (int) $stock->quantity,
                        'reserved_before' => $beforeReserved, 'reserved_after' => (int) $stock->reserved_quantity,
                        'quarantine_change' => 0, 'quarantine_before' => $beforeQuarantined, 'quarantine_after' => $beforeQuarantined,
                        'actor_user_id' => $actorId, 'note' => 'Warehouse stock dispatched for order '.$orderId.'.',
                    ]);
                    $order = Order::query()->whereKey($orderId)->firstOrFail();
                    $this->cogs->postShipmentCost($stock, $movement, $order, $item, $actorId);
                    $allocation->update(['status' => 'shipped', 'shipped_at' => now()]);
                }
            }
        }, 3);
    }
}
