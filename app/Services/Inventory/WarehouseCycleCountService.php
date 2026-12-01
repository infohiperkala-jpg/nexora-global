<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseCycleCount;
use App\Models\WarehouseCycleCountLine;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WarehouseCycleCountService
{
    public function addLine(WarehouseCycleCount $count, Product $product, ?ProductVariant $variant, int $counted, int $actorId): WarehouseCycleCountLine
    {
        return DB::transaction(function () use ($count, $product, $variant, $counted, $actorId): WarehouseCycleCountLine {
            $lockedCount = WarehouseCycleCount::query()->whereKey($count->id)->lockForUpdate()->firstOrFail();
            if ($lockedCount->status !== 'draft') {
                throw ValidationException::withMessages(['count' => 'Only draft cycle counts can be edited.']);
            }
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            if ((int) $lockedProduct->store_id !== (int) $lockedCount->store_id) {
                throw ValidationException::withMessages(['product_id' => 'Product does not belong to this store.']);
            }
            $lockedVariant = null;
            if ($variant) {
                $lockedVariant = ProductVariant::query()->where('product_id', $lockedProduct->id)->whereKey($variant->id)->lockForUpdate()->firstOrFail();
            } elseif ($lockedProduct->variants()->exists()) {
                throw ValidationException::withMessages(['product_variant_id' => 'Select a variant for this product.']);
            }
            $key = $lockedVariant ? 'variant:'.$lockedVariant->id : 'product:'.$lockedProduct->id;
            $stock = WarehouseStock::query()->where('warehouse_id', $lockedCount->warehouse_id)->where('stock_key', $key)->lockForUpdate()->first();
            if (! $stock) {
                throw ValidationException::withMessages(['product_id' => 'This item has no stock row in the selected warehouse. Allocate stock before counting.']);
            }
            $expected = (int) $stock->quantity;
            return WarehouseCycleCountLine::query()->updateOrCreate(
                ['cycle_count_id' => $lockedCount->id, 'stock_key' => $key],
                ['product_id' => $lockedProduct->id, 'product_variant_id' => $lockedVariant?->id,
                    'expected_quantity' => $expected, 'counted_quantity' => $counted, 'variance' => $counted - $expected]
            );
        }, 3);
    }

    public function complete(WarehouseCycleCount $count, int $actorId): void
    {
        DB::transaction(function () use ($count, $actorId): void {
            $locked = WarehouseCycleCount::query()->whereKey($count->id)->lockForUpdate()->with('lines')->firstOrFail();
            if ($locked->status !== 'draft' || $locked->lines->isEmpty()) {
                throw ValidationException::withMessages(['count' => 'Only a non-empty draft count can be completed.']);
            }
            Warehouse::query()->whereKey($locked->warehouse_id)->lockForUpdate()->firstOrFail();

            foreach ($locked->lines->sortBy('product_id') as $line) {
                $product = Product::query()->whereKey($line->product_id)->lockForUpdate()->firstOrFail();
                $variant = $line->product_variant_id
                    ? ProductVariant::query()->where('product_id', $product->id)->whereKey($line->product_variant_id)->lockForUpdate()->firstOrFail()
                    : null;
                $stock = WarehouseStock::query()->where('warehouse_id', $locked->warehouse_id)->where('stock_key', $line->stock_key)->lockForUpdate()->firstOrFail();
                $before = (int) $stock->quantity;
                $reserved = (int) $stock->reserved_quantity;
                if ($before !== (int) $line->expected_quantity) {
                    throw ValidationException::withMessages(['count' => 'Stock changed after the count was recorded. Re-enter the physical count for '.$product->name.'.']);
                }
                if ((int) $line->counted_quantity < $reserved) {
                    throw ValidationException::withMessages(['count' => 'Counted stock cannot be below reserved quantity for '.$product->name.'.']);
                }
                $change = (int) $line->counted_quantity - $before;
                if ($change === 0) {
                    continue;
                }
                if ($variant) {
                    $globalBefore = (int) $variant->stock_quantity;
                    $globalAfter = $globalBefore + $change;
                    $aggregateBefore = (int) $product->stock_quantity;
                    if ($globalAfter < 0 || $aggregateBefore + $change < 0) {
                        throw ValidationException::withMessages(['count' => 'The count would make global variant stock negative.']);
                    }
                    $variant->forceFill(['stock_quantity' => $globalAfter])->save();
                    $product->forceFill(['stock_quantity' => $aggregateBefore + $change])->save();
                } else {
                    $globalBefore = (int) $product->stock_quantity;
                    $globalAfter = $globalBefore + $change;
                    if ($globalAfter < 0) {
                        throw ValidationException::withMessages(['count' => 'The count would make global stock negative.']);
                    }
                    $product->forceFill(['stock_quantity' => $globalAfter])->save();
                }
                $stock->quantity = (int) $line->counted_quantity;
                $stock->save();

                WarehouseStockMovement::query()->create([
                    'warehouse_id' => $locked->warehouse_id, 'product_id' => $product->id,
                    'product_variant_id' => $variant?->id, 'movement_type' => 'cycle_count_adjustment',
                    'quantity_change' => $change, 'reserved_change' => 0,
                    'quantity_before' => $before, 'quantity_after' => (int) $stock->quantity,
                    'reserved_before' => $reserved, 'reserved_after' => $reserved,
                    'actor_user_id' => $actorId, 'note' => 'Cycle count '.$locked->reference.' variance adjustment.',
                ]);
                InventoryMovement::query()->create([
                    'product_id' => $product->id, 'product_variant_id' => $variant?->id,
                    'movement_type' => 'cycle_count_adjustment', 'quantity_change' => $change,
                    'quantity_before' => $variant ? $globalBefore : $globalBefore,
                    'quantity_after' => $globalAfter, 'reference_type' => 'warehouse_cycle_count',
                    'reference_id' => $locked->id, 'actor_user_id' => $actorId,
                    'note' => 'Warehouse '.$locked->warehouse_id.' cycle count '.$locked->reference.'.',
                ]);
            }

            $locked->update(['status' => 'completed', 'completed_by' => $actorId, 'completed_at' => now()]);
        }, 3);
    }
}
