<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturnRequest;
use App\Models\PlatformSetting;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Services\Inventory\InventoryMovementService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderReturnService
{
    private const ACTIVE_STATUSES = ['requested', 'under_review', 'approved', 'item_received', 'refund_pending', 'partially_refunded', 'refunded'];

    public function create(Order $order, OrderItem $item, User $buyer, string $quantity, string $reason, ?string $note): OrderReturnRequest
    {
        return DB::transaction(function () use ($order, $item, $buyer, $quantity, $reason, $note): OrderReturnRequest {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedItem = OrderItem::query()->whereKey($item->id)->where('order_id', $lockedOrder->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedOrder->user_id !== (int) $buyer->id) {
                abort(404);
            }
            if ($lockedOrder->status === 'cancelled' || ! $lockedOrder->paymentAttempts()
                ->where('status', 'succeeded')
                ->where('amount', $lockedOrder->grand_total)
                ->where('currency_code', $lockedOrder->currency_code)
                ->exists()) {
                throw ValidationException::withMessages(['order' => 'Returns require a paid order with a verified successful payment.']);
            }
            if (! $lockedItem->store_id || ! $lockedOrder->fulfillments()
                ->where('store_id', $lockedItem->store_id)
                ->where('status', 'delivered')->exists()) {
                throw ValidationException::withMessages(['order_item_id' => 'This item must be confirmed delivered before a return can be requested.']);
            }

            $windowDays = max(0, min(365, (int) PlatformSetting::read('returns.window_days', 30)));
            if (! $lockedOrder->placed_at || $lockedOrder->placed_at->lt(now()->subDays($windowDays))) {
                throw ValidationException::withMessages(['order' => 'The return window for this order has expired.']);
            }

            $requestedMilli = $this->quantityToMilli($quantity);
            $purchasedMilli = $this->quantityToMilli((string) $lockedItem->quantity);
            $alreadyRequestedMilli = 0;
            $prior = OrderReturnRequest::query()->where('order_item_id', $lockedItem->id)
                ->whereIn('status', self::ACTIVE_STATUSES)->lockForUpdate()->pluck('quantity');
            foreach ($prior as $priorQuantity) {
                $alreadyRequestedMilli += $this->quantityToMilli((string) $priorQuantity);
            }
            if ($requestedMilli <= 0 || $requestedMilli + $alreadyRequestedMilli > $purchasedMilli) {
                throw ValidationException::withMessages(['quantity' => 'Requested return quantity exceeds the remaining eligible quantity.']);
            }

            $returnRequest = OrderReturnRequest::query()->create([
                'request_number' => 'RET-'.strtoupper(Str::random(14)),
                'order_id' => $lockedOrder->id,
                'order_item_id' => $lockedItem->id,
                'user_id' => $buyer->id,
                'quantity' => intdiv($requestedMilli, 1000).'.'.str_pad((string) ($requestedMilli % 1000), 3, '0', STR_PAD_LEFT),
                'reason_code' => $reason,
                'buyer_note' => $note,
                'status' => 'requested',
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($returnRequest->id, $buyer->id, 'Buyer submitted a return request.'));
            return $returnRequest;
        }, 3);
    }

    public function review(OrderReturnRequest $request, int $adminId, string $decision, ?string $note): void
    {
        DB::transaction(function () use ($request, $adminId, $decision, $note): void {
            $locked = OrderReturnRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['requested', 'under_review'], true) || ! in_array($decision, ['approve', 'reject'], true)) {
                throw ValidationException::withMessages(['request' => 'This return request is no longer awaiting review.']);
            }
            $locked->update([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'admin_note' => $note,
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($locked->id, $adminId, $note ?? 'Administrator reviewed the return request.'));
        }, 3);
    }

    public function confirmItemReceived(
        OrderReturnRequest $request,
        int $adminId,
        string $note,
        ?string $disposition = null,
        ?int $warehouseId = null,
    ): void {
        DB::transaction(function () use ($request, $adminId, $note, $disposition, $warehouseId): void {
            $locked = OrderReturnRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'approved' || $locked->inventory_processed_at !== null) {
                throw ValidationException::withMessages(['request' => 'Only an unprocessed approved return can be marked as received.']);
            }

            $item = OrderItem::query()->whereKey($locked->order_item_id)->lockForUpdate()->firstOrFail();
            $product = $item->product_id ? Product::query()->whereKey($item->product_id)->lockForUpdate()->first() : null;
            $finalDisposition = 'not_tracked';
            $stockQuantity = $this->quantityToMilli((string) $locked->quantity);

            if ($product?->track_inventory) {
                if ($stockQuantity % 1000 !== 0) {
                    throw ValidationException::withMessages(['quantity' => 'Inventory-tracked returns must use whole-unit quantities.']);
                }
                if (! in_array($disposition, ['restock', 'quarantine', 'scrap'], true)) {
                    throw ValidationException::withMessages(['inventory_disposition' => 'Choose whether the returned item is saleable, quarantined, or scrapped.']);
                }
                $finalDisposition = $disposition;
                if ($disposition === 'scrap') {
                    // Scrapped returns never enter warehouse saleable/quarantine stock.
                    // Keep the product-level inventory movement audit, while valuation
                    // remains blocked until return-cost accounting is implemented.
                    $inventory = app(InventoryMovementService::class);
                    if ($item->product_variant_id) {
                        $variant = ProductVariant::query()->where('product_id', $product->id)->whereKey($item->product_variant_id)->lockForUpdate()->firstOrFail();
                        $inventory->moveVariant($product, $variant, 0, 'return_scrapped', OrderReturnRequest::class, (int) $locked->id, $adminId, 'Returned goods were scrapped and never added to saleable stock.');
                    } else {
                        $inventory->move($product, 0, 'return_scrapped', OrderReturnRequest::class, (int) $locked->id, $adminId, 'Returned goods were scrapped and never added to saleable stock.');
                    }
                }

                if (in_array($disposition, ['restock', 'quarantine'], true)) {
                    if (! $warehouseId) {
                        throw ValidationException::withMessages(['warehouse_id' => 'Select the warehouse receiving the returned item.']);
                    }
                    $warehouse = Warehouse::query()->whereKey($warehouseId)->where('store_id', $item->store_id)->where('is_active', true)->lockForUpdate()->first();
                    if (! $warehouse) {
                        throw ValidationException::withMessages(['warehouse_id' => 'The selected warehouse is not active for this seller.']);
                    }

                    $quantity = intdiv($stockQuantity, 1000);
                    $stockKey = $item->product_variant_id ? 'variant:'.$item->product_variant_id : 'product:'.$product->id;
                    $stock = WarehouseStock::query()->where('warehouse_id', $warehouse->id)->where('stock_key', $stockKey)->lockForUpdate()->first();
                    if (! $stock) {
                        $stock = WarehouseStock::query()->create([
                            'warehouse_id' => $warehouse->id,
                            'product_id' => $product->id,
                            'product_variant_id' => $item->product_variant_id,
                            'stock_key' => $stockKey,
                            'quantity' => 0,
                            'reserved_quantity' => 0,
                            'quarantined_quantity' => 0,
                        ]);
                    }
                    $beforeQuantity = (int) $stock->quantity;
                    $beforeQuarantined = (int) $stock->quarantined_quantity;
                    $stock->quantity = $beforeQuantity + $quantity;
                    if ($disposition === 'quarantine') {
                        $stock->quarantined_quantity = $beforeQuarantined + $quantity;
                    }
                    $stock->save();

                    WarehouseStockMovement::query()->create([
                        'warehouse_id' => $warehouse->id,
                        'product_id' => $product->id,
                        'product_variant_id' => $item->product_variant_id,
                        'movement_type' => $disposition === 'restock' ? 'return_restock' : 'return_quarantined',
                        'quantity_change' => $quantity,
                        'quarantine_change' => $disposition === 'quarantine' ? $quantity : 0,
                        'quantity_before' => $beforeQuantity,
                        'quantity_after' => (int) $stock->quantity,
                        'quarantine_before' => $beforeQuarantined,
                        'quarantine_after' => (int) $stock->quarantined_quantity,
                        'actor_user_id' => $adminId,
                        'note' => 'Received return '.$locked->request_number.'.',
                    ]);

                    if ($disposition === 'restock') {
                        $inventory = app(InventoryMovementService::class);
                        if ($item->product_variant_id) {
                            $variant = ProductVariant::query()->where('product_id', $product->id)->whereKey($item->product_variant_id)->lockForUpdate()->firstOrFail();
                            $inventory->moveVariant($product, $variant, $quantity, 'return_restock', OrderReturnRequest::class, (int) $locked->id, $adminId, 'Saleable returned goods restocked.');
                        } else {
                            $inventory->move($product, $quantity, 'return_restock', OrderReturnRequest::class, (int) $locked->id, $adminId, 'Saleable returned goods restocked.');
                        }
                    }
                }
            }

            $locked->update([
                'status' => 'item_received',
                'admin_note' => $note,
                'reviewed_by' => $adminId,
                'received_at' => now(),
                'inventory_disposition' => $finalDisposition,
                'inventory_warehouse_id' => in_array($finalDisposition, ['restock', 'quarantine'], true) ? $warehouseId : null,
                'inventory_processed_at' => now(),
                'inventory_note' => $note,
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($locked->id, $adminId, $note));
        }, 3);
    }


    public function resolveQuarantine(OrderReturnRequest $request, int $adminId, string $decision, string $note): void
    {
        DB::transaction(function () use ($request, $adminId, $decision, $note): void {
            $locked = OrderReturnRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'item_received' || $locked->inventory_disposition !== 'quarantine' || ! in_array($decision, ['restock', 'scrap'], true)) {
                throw ValidationException::withMessages(['request' => 'Only quarantined returned goods can be released or scrapped.']);
            }

            $item = OrderItem::query()->whereKey($locked->order_item_id)->lockForUpdate()->firstOrFail();
            $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->firstOrFail();
            $warehouse = Warehouse::query()->whereKey($locked->inventory_warehouse_id)->where('store_id', $item->store_id)->lockForUpdate()->firstOrFail();
            $stockKey = $item->product_variant_id ? 'variant:'.$item->product_variant_id : 'product:'.$product->id;
            $stock = WarehouseStock::query()->where('warehouse_id', $warehouse->id)->where('stock_key', $stockKey)->lockForUpdate()->firstOrFail();
            $milli = $this->quantityToMilli((string) $locked->quantity);
            if ($milli % 1000 !== 0) {
                throw ValidationException::withMessages(['quantity' => 'Inventory-tracked returns must use whole-unit quantities.']);
            }
            $quantity = intdiv($milli, 1000);
            if ((int) $stock->quarantined_quantity < $quantity || (int) $stock->quantity < $quantity) {
                throw new \RuntimeException('Quarantine stock is inconsistent with the return receipt.');
            }

            $beforeQuantity = (int) $stock->quantity;
            $beforeQuarantined = (int) $stock->quarantined_quantity;
            $stock->quarantined_quantity = $beforeQuarantined - $quantity;
            if ($decision === 'scrap') {
                $stock->quantity = $beforeQuantity - $quantity;
            }
            $stock->save();

            WarehouseStockMovement::query()->create([
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'product_variant_id' => $item->product_variant_id,
                'movement_type' => $decision === 'restock' ? 'quarantine_released' : 'quarantine_scrapped',
                'quantity_change' => $decision === 'scrap' ? -$quantity : 0,
                'quarantine_change' => -$quantity,
                'quantity_before' => $beforeQuantity,
                'quantity_after' => (int) $stock->quantity,
                'quarantine_before' => $beforeQuarantined,
                'quarantine_after' => (int) $stock->quarantined_quantity,
                'actor_user_id' => $adminId,
                'note' => mb_substr('Quarantine decision for return '.$locked->request_number.': '.$note, 0, 255),
            ]);

            if ($decision === 'restock') {
                $inventory = app(InventoryMovementService::class);
                if ($item->product_variant_id) {
                    $variant = ProductVariant::query()->where('product_id', $product->id)->whereKey($item->product_variant_id)->lockForUpdate()->firstOrFail();
                    $inventory->moveVariant($product, $variant, $quantity, 'return_restock', OrderReturnRequest::class, (int) $locked->id, $adminId, 'Quarantined returned goods passed inspection.');
                } else {
                    $inventory->move($product, $quantity, 'return_restock', OrderReturnRequest::class, (int) $locked->id, $adminId, 'Quarantined returned goods passed inspection.');
                }
            }

            $locked->update([
                'inventory_disposition' => $decision,
                'inventory_processed_at' => now(),
                'inventory_note' => $note,
                'admin_note' => $note,
                'reviewed_by' => $adminId,
            ]);
        }, 3);
    }

    public function queueRefund(OrderReturnRequest $request, int $adminId, string $note): void
    {
        DB::transaction(function () use ($request, $adminId, $note): void {
            $locked = OrderReturnRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'item_received' || $locked->inventory_disposition === 'quarantine') {
                throw ValidationException::withMessages(['request' => 'The returned item must be received before refund review.']);
            }
            $locked->update([
                'status' => 'refund_pending',
                'admin_note' => $note,
                'reviewed_by' => $adminId,
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($locked->id, $adminId, $note));
        }, 3);
    }

    private function quantityToMilli(string $value): int
    {
        if (! preg_match('/^\d+(?:\.\d{1,3})?$/', $value)) {
            throw ValidationException::withMessages(['quantity' => 'Enter a valid quantity with up to three decimal places.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        if (strlen($whole) > 10) {
            throw ValidationException::withMessages(['quantity' => 'Quantity is outside the supported range.']);
        }
        return ((int) $whole * 1000) + (int) str_pad($fraction, 3, '0');
    }
}
