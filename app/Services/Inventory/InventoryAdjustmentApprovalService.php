<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\InventoryAdjustmentRequest;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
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
            if ($change !== 0) {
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

                $stock->quantity = $target;
                $stock->save();

                WarehouseStockMovement::query()->create([
                    'warehouse_id' => $warehouse->id,
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'movement_type' => 'approved_adjustment',
                    'quantity_change' => $change,
                    'reserved_change' => 0,
                    'quarantine_change' => 0,
                    'quantity_before' => $before,
                    'quantity_after' => $target,
                    'reserved_before' => $reserved,
                    'reserved_after' => $reserved,
                    'quarantine_before' => $quarantined,
                    'quarantine_after' => $quarantined,
                    'actor_user_id' => $reviewerId,
                    'note' => 'Approved adjustment request #'.$lockedRequest->id.': '.mb_substr($lockedRequest->reason, 0, 170),
                ]);

                InventoryMovement::query()->create([
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'movement_type' => 'approved_adjustment',
                    'quantity_change' => $change,
                    'quantity_before' => $globalBefore,
                    'quantity_after' => $globalAfter,
                    'reference_type' => InventoryAdjustmentRequest::class,
                    'reference_id' => $lockedRequest->id,
                    'actor_user_id' => $reviewerId,
                    'note' => 'Approved warehouse adjustment request #'.$lockedRequest->id.'.',
                ]);
            }

            $lockedRequest->forceFill([
                'status' => 'applied',
                'reviewed_by' => $reviewerId,
                'review_note' => $reviewNote,
                'reviewed_at' => now(),
                'applied_at' => now(),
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
                'status' => 'rejected',
                'reviewed_by' => $reviewerId,
                'review_note' => $reviewNote,
                'reviewed_at' => now(),
            ])->save();
        }, 3);
    }
}
