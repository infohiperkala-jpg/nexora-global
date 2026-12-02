<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseReceipt;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Accounting\GoodsReceiptAccountingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PurchaseReceivingService
{
    public function __construct(
        private readonly WeightedAverageCostingService $costing,
        private readonly GoodsReceiptAccountingService $goodsReceiptAccounting
    ) {}

    public function post(PurchaseReceipt $receipt, int $actorId): void
    {
        DB::transaction(function () use ($receipt, $actorId): void {
            $lockedReceipt = PurchaseReceipt::query()->whereKey($receipt->id)->lockForUpdate()->with('lines')->firstOrFail();
            if ($lockedReceipt->status !== 'draft' || $lockedReceipt->lines->isEmpty()) {
                throw ValidationException::withMessages(['receipt' => 'Only a non-empty draft receipt can be posted.']);
            }
            $order = PurchaseOrder::query()->whereKey($lockedReceipt->purchase_order_id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, ['approved', 'partially_received'], true)) {
                throw ValidationException::withMessages(['receipt' => 'The purchase order must be approved and open for receiving.']);
            }
            $warehouse = Warehouse::query()->whereKey($lockedReceipt->warehouse_id)->lockForUpdate()->firstOrFail();
            if ((int) $warehouse->store_id !== (int) $lockedReceipt->store_id || ! $warehouse->is_active) {
                throw ValidationException::withMessages(['receipt' => 'The receiving warehouse is not active for this store.']);
            }

            foreach ($lockedReceipt->lines as $receiptLine) {
                $line = PurchaseOrderLine::query()->whereKey($receiptLine->purchase_order_line_id)->lockForUpdate()->firstOrFail();
                if ((int) $line->purchase_order_id !== (int) $order->id) {
                    throw ValidationException::withMessages(['receipt' => 'Receipt line does not belong to this purchase order.']);
                }
                $newReceived = (int) $line->received_quantity + (int) $receiptLine->received_quantity;
                if ($newReceived > (int) $line->ordered_quantity) {
                    throw ValidationException::withMessages(['receipt' => 'Received quantity cannot exceed the remaining ordered quantity.']);
                }
                $product = Product::query()->whereKey($line->product_id)->lockForUpdate()->firstOrFail();
                if ((int) $product->store_id !== (int) $order->store_id) {
                    throw ValidationException::withMessages(['receipt' => 'Purchase item does not belong to this store.']);
                }
                $variant = $line->product_variant_id
                    ? ProductVariant::query()->where('product_id', $product->id)->whereKey($line->product_variant_id)->lockForUpdate()->firstOrFail()
                    : null;
                $stock = WarehouseStock::query()->where('warehouse_id', $warehouse->id)->where('stock_key', $line->stock_key)->lockForUpdate()->first();
                $before = (int) ($stock?->quantity ?? 0);
                $reserved = (int) ($stock?->reserved_quantity ?? 0);
                $stock ??= new WarehouseStock([
                    'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
                    'product_variant_id' => $variant?->id, 'stock_key' => $line->stock_key,
                    'quantity' => 0, 'reserved_quantity' => 0,
                ]);
                $stock->quantity = $before + (int) $receiptLine->received_quantity;
                $stock->save();
                $quantityAfter = $before + (int) $receiptLine->received_quantity;
                $this->costing->apply($lockedReceipt, $receiptLine, $line, $stock, $before, $quantityAfter, $actorId);

                if ($variant) {
                    $globalBefore = (int) $variant->stock_quantity;
                    $variant->forceFill(['stock_quantity' => $globalBefore + (int) $receiptLine->received_quantity])->save();
                    $globalAfter = (int) $product->stock_quantity + (int) $receiptLine->received_quantity;
                    $product->forceFill(['stock_quantity' => $globalAfter])->save();
                } else {
                    $globalBefore = (int) $product->stock_quantity;
                    $globalAfter = $globalBefore + (int) $receiptLine->received_quantity;
                    $product->forceFill(['stock_quantity' => $globalAfter])->save();
                }

                $line->update(['received_quantity' => $newReceived]);
                $movement = WarehouseStockMovement::query()->create([
                    'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
                    'product_variant_id' => $variant?->id, 'movement_type' => 'purchase_receipt',
                    'quantity_change' => (int) $receiptLine->received_quantity,
                    'reserved_change' => 0, 'quantity_before' => $before, 'quantity_after' => (int) $stock->quantity,
                    'reserved_before' => $reserved, 'reserved_after' => $reserved,
                    'actor_user_id' => $actorId, 'note' => 'Goods receipt '.$lockedReceipt->reference,
                ]);
                $stock->forceFill(['last_valued_movement_id' => $movement->id])->save();
                InventoryMovement::query()->create([
                    'product_id' => $product->id, 'product_variant_id' => $variant?->id,
                    'movement_type' => 'purchase_receipt', 'quantity_change' => (int) $receiptLine->received_quantity,
                    'quantity_before' => $globalBefore, 'quantity_after' => $globalAfter,
                    'reference_type' => 'purchase_receipt', 'reference_id' => $lockedReceipt->id,
                    'actor_user_id' => $actorId, 'note' => 'Supplier receipt '.$lockedReceipt->reference,
                ]);
            }

            $order->load('lines');
            $allReceived = $order->lines->every(fn (PurchaseOrderLine $line): bool => (int) $line->received_quantity >= (int) $line->ordered_quantity);
            $order->update(['status' => $allReceived ? 'received' : 'partially_received']);
            $this->goodsReceiptAccounting->postReceipt($lockedReceipt, $order, $actorId);
            $lockedReceipt->update(['status' => 'posted', 'posted_by' => $actorId, 'posted_at' => now()]);
        }, 3);
    }
}
