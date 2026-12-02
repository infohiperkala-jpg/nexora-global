<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryMovementService
{
    public function recordOpening(Product $product, int $actorId): ?InventoryMovement
    {
        return DB::transaction(function () use ($product, $actorId): ?InventoryMovement {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $quantity = (int) $locked->stock_quantity;
            if ($quantity === 0) {
                return null;
            }

            return InventoryMovement::query()->create([
                'product_id' => $locked->id,
                'movement_type' => 'opening',
                'quantity_change' => $quantity,
                'quantity_before' => 0,
                'quantity_after' => $quantity,
                'reference_type' => 'product',
                'reference_id' => $locked->id,
                'actor_user_id' => $actorId,
                'note' => 'Initial stock recorded when product was created.',
            ]);
        }, 3);
    }

    public function setStock(Product $product, int $targetQuantity, int $actorId, string $note): ?InventoryMovement
    {
        if ($targetQuantity < 0) {
            throw ValidationException::withMessages(['stock_quantity' => 'Stock quantity cannot be negative.']);
        }

        return DB::transaction(function () use ($product, $targetQuantity, $actorId, $note): ?InventoryMovement {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $before = (int) $locked->stock_quantity;
            $warehouseAvailable = (int) WarehouseStock::query()->where('product_id', $locked->id)->whereNull('product_variant_id')->selectRaw('COALESCE(SUM(quantity - reserved_quantity - quarantined_quantity), 0) as available')->value('available');
            if ($warehouseAvailable > $targetQuantity) {
                throw ValidationException::withMessages(['stock_quantity' => 'Product stock cannot be reduced below the unreserved quantity allocated across warehouses.']);
            }
            if ($before === $targetQuantity) {
                return null;
            }
            $locked->forceFill(['stock_quantity' => $targetQuantity])->save();
            $change = $targetQuantity - $before;

            return InventoryMovement::query()->create([
                'product_id' => $locked->id,
                'movement_type' => 'manual_adjustment',
                'quantity_change' => $change,
                'quantity_before' => $before,
                'quantity_after' => $targetQuantity,
                'reference_type' => null,
                'reference_id' => null,
                'actor_user_id' => $actorId,
                'note' => $note,
            ]);
        }, 3);
    }

    public function setVariantStock(Product $product, \App\Models\ProductVariant $variant, int $targetQuantity, int $actorId, string $note): ?InventoryMovement
    {
        if ($targetQuantity < 0) {
            throw ValidationException::withMessages(['stock_quantity' => 'Variant stock cannot be negative.']);
        }
        return DB::transaction(function () use ($product, $variant, $targetQuantity, $actorId, $note): ?InventoryMovement {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $lockedVariant = \App\Models\ProductVariant::query()->where('product_id', $lockedProduct->id)->lockForUpdate()->findOrFail($variant->id);
            $before = (int) $lockedVariant->stock_quantity;
            $warehouseAvailable = (int) WarehouseStock::query()->where('product_id', $lockedProduct->id)->where('product_variant_id', $lockedVariant->id)->selectRaw('COALESCE(SUM(quantity - reserved_quantity - quarantined_quantity), 0) as available')->value('available');
            if ($warehouseAvailable > $targetQuantity) {
                throw ValidationException::withMessages(['stock_quantity' => 'Variant stock cannot be reduced below the unreserved quantity allocated across warehouses.']);
            }
            if ($before === $targetQuantity) {
                return null;
            }
            $aggregateBefore = (int) $lockedProduct->stock_quantity;
            $aggregateAfter = $aggregateBefore + ($targetQuantity - $before);
            if ($aggregateAfter < 0) {
                throw ValidationException::withMessages(['stock_quantity' => 'Aggregate product stock cannot become negative.']);
            }
            $lockedVariant->forceFill(['stock_quantity' => $targetQuantity])->save();
            $lockedProduct->forceFill(['stock_quantity' => $aggregateAfter])->save();
            return InventoryMovement::query()->create([
                'product_id' => $lockedProduct->id, 'product_variant_id' => $lockedVariant->id,
                'movement_type' => 'variant_adjustment', 'quantity_change' => $targetQuantity - $before,
                'quantity_before' => $before, 'quantity_after' => $targetQuantity,
                'reference_type' => null, 'reference_id' => null, 'actor_user_id' => $actorId, 'note' => $note,
            ]);
        }, 3);
    }

    public function moveVariant(Product $product, \App\Models\ProductVariant $variant, int $change, string $type, string $referenceType, int $referenceId, int $actorId, ?string $note = null): InventoryMovement
    {
        return DB::transaction(function () use ($product, $variant, $change, $type, $referenceType, $referenceId, $actorId, $note): InventoryMovement {
            $lockedProduct = Product::query()->lockForUpdate()->findOrFail($product->id);
            $lockedVariant = \App\Models\ProductVariant::query()->where('product_id', $lockedProduct->id)->lockForUpdate()->findOrFail($variant->id);
            $existing = InventoryMovement::query()->where('product_id', $lockedProduct->id)
                ->where('product_variant_id', $lockedVariant->id)->where('movement_type', $type)
                ->where('reference_type', $referenceType)->where('reference_id', $referenceId)->first();
            if ($existing) {
                return $existing;
            }
            $before = (int) $lockedVariant->stock_quantity;
            $after = $before + $change;
            $aggregateAfter = (int) $lockedProduct->stock_quantity + $change;
            if ($after < 0 || $aggregateAfter < 0) {
                throw ValidationException::withMessages(['inventory' => 'The variant movement would make stock negative.']);
            }
            $lockedVariant->forceFill(['stock_quantity' => $after])->save();
            $lockedProduct->forceFill(['stock_quantity' => $aggregateAfter])->save();

            return InventoryMovement::query()->create([
                'product_id' => $lockedProduct->id, 'product_variant_id' => $lockedVariant->id,
                'movement_type' => $type, 'quantity_change' => $change,
                'quantity_before' => $before, 'quantity_after' => $after,
                'reference_type' => $referenceType, 'reference_id' => $referenceId,
                'actor_user_id' => $actorId, 'note' => $note,
            ]);
        }, 3);
    }

    public function move(Product $product, int $change, string $type, string $referenceType, int $referenceId, int $actorId, ?string $note = null): InventoryMovement
    {
        return DB::transaction(function () use ($product, $change, $type, $referenceType, $referenceId, $actorId, $note): InventoryMovement {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);
            $existing = InventoryMovement::query()
                ->where('product_id', $locked->id)
                ->where('movement_type', $type)
                ->where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->first();
            if ($existing) {
                return $existing;
            }

            $before = (int) $locked->stock_quantity;
            $after = $before + $change;
            if ($after < 0) {
                throw ValidationException::withMessages(['inventory' => 'The stock movement would make inventory negative.']);
            }
            $locked->forceFill(['stock_quantity' => $after])->save();

            return InventoryMovement::query()->create([
                'product_id' => $locked->id,
                'movement_type' => $type,
                'quantity_change' => $change,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'actor_user_id' => $actorId,
                'note' => $note,
            ]);
        }, 3);
    }
}
