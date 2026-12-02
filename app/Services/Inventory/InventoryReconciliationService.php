<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Models\OrderItemWarehouseAllocation;
use Illuminate\Support\Collection;

final class InventoryReconciliationService
{
    /**
     * Read-only audit. It reports differences and never changes stock or ledger rows.
     *
     * @return array{items: Collection<int, array<string, mixed>>, scanned_products: int, scanned_stocks: int}
     */
    public function audit(): array
    {
        $issues = collect();
        $productCount = 0;
        $stockCount = 0;

        Product::query()->where('track_inventory', true)->with(['variants', 'warehouseStocks.warehouse'])->chunkById(100, function ($products) use ($issues, &$productCount, &$stockCount): void {
            $productIds = $products->pluck('id')->all();
            $storeIds = $products->pluck('store_id')->unique()->all();
            $activeStoreIds = Warehouse::query()->whereIn('store_id', $storeIds)->where('is_active', true)->distinct()->pluck('store_id')->flip();

            $latestMovements = InventoryMovement::query()->whereIn('product_id', $productIds)->orderByDesc('id')->get()
                ->unique(fn (InventoryMovement $movement) => $movement->product_id.'|'.($movement->product_variant_id ?? 0))
                ->keyBy(fn (InventoryMovement $movement) => $movement->product_id.'|'.($movement->product_variant_id ?? 0));

            $reservedAllocations = OrderItemWarehouseAllocation::query()->where('status', 'reserved')
                ->whereHas('orderItem', fn ($query) => $query->whereIn('product_id', $productIds))
                ->with('orderItem:id,product_id,product_variant_id')->get()
                ->groupBy(fn (OrderItemWarehouseAllocation $allocation) => $allocation->orderItem->product_id.'|'.($allocation->orderItem->product_variant_id ?? 0).'|'.$allocation->warehouse_id)
                ->map(fn ($rows) => (int) $rows->sum('quantity'));

            foreach ($products as $product) {
                $productCount++;
                $variants = $product->variants;
                if ($variants->isNotEmpty()) {
                    $variantTotal = (int) $variants->sum('stock_quantity');
                    if ((int) $product->stock_quantity !== $variantTotal) {
                        $issues->push($this->issue('high', 'product_variant_total', 'موجودی تجمیعی محصول با مجموع گونه‌ها برابر نیست', $product->name, (int) $product->stock_quantity, $variantTotal, 'پس از بررسی گردش‌ها، موجودی والد و گونه‌ها را با سند اصلاحی هماهنگ کنید.'));
                    }
                }

                $entities = $variants->isNotEmpty()
                    ? $variants->map(fn ($variant) => ['id' => $variant->id, 'label' => $product->name.' / '.$variant->name, 'quantity' => (int) $variant->stock_quantity, 'variant_id' => $variant->id])
                    : collect([['id' => $product->id, 'label' => $product->name, 'quantity' => (int) $product->stock_quantity, 'variant_id' => null]]);

                $hasActiveWarehouses = $activeStoreIds->has($product->store_id);

                foreach ($entities as $entity) {
                    $stocks = $product->warehouseStocks->filter(fn ($stock) => $entity['variant_id']
                        ? (int) $stock->product_variant_id === (int) $entity['variant_id']
                        : $stock->product_variant_id === null);
                    $activeStocks = $stocks->filter(fn ($stock) => $stock->warehouse?->is_active);
                    $warehouseSaleable = (int) $activeStocks->sum(fn ($stock) => (int) $stock->quantity - (int) $stock->reserved_quantity - (int) $stock->quarantined_quantity);
                    if ($hasActiveWarehouses && $warehouseSaleable !== $entity['quantity']) {
                        $issues->push($this->issue('medium', 'warehouse_global_balance', 'موجودی قابل‌فروش انبارها با موجودی کل برابر نیست', $entity['label'], $entity['quantity'], $warehouseSaleable, 'موجودی‌های خارج از انبار، انبارهای فعال و گردش‌های اخیر را تطبیق دهید.'));
                    }

                    foreach ($stocks as $stock) {
                        $stockCount++;
                        $quantity = (int) $stock->quantity;
                        $reserved = (int) $stock->reserved_quantity;
                        $quarantined = (int) $stock->quarantined_quantity;
                        $subject = $entity['label'].' · '.($stock->warehouse?->name ?? 'انبار حذف‌شده');
                        if ($quantity < 0 || $reserved < 0 || $quarantined < 0 || $reserved + $quarantined > $quantity) {
                            $issues->push($this->issue('critical', 'warehouse_bounds', 'مقادیر فیزیکی، رزرو یا قرنطینه در محدوده معتبر نیست', $subject, $quantity, ['reserved' => $reserved, 'quarantined' => $quarantined], 'ابتدا تخصیص‌های باز و گردش‌های انبار را بررسی کنید؛ اصلاح خودکار انجام نشد.'));
                        }

                        $lastWarehouseMovement = WarehouseStockMovement::query()
                            ->where('warehouse_id', $stock->warehouse_id)
                            ->where('product_id', $product->id)
                            ->when($entity['variant_id'], fn ($query) => $query->where('product_variant_id', $entity['variant_id']), fn ($query) => $query->whereNull('product_variant_id'))
                            ->orderByDesc('id')
                            ->first();
                        if ($lastWarehouseMovement && (
                            (int) $lastWarehouseMovement->quantity_after !== $quantity
                            || (int) $lastWarehouseMovement->reserved_after !== $reserved
                            || (int) $lastWarehouseMovement->quarantine_after !== $quarantined
                        )) {
                            $issues->push($this->issue('high', 'warehouse_movement_ledger_mismatch', 'آخرین گردش انبار با مانده فعلی انبار برابر نیست', $subject,
                                ['quantity' => $quantity, 'reserved' => $reserved, 'quarantined' => $quarantined],
                                ['quantity' => (int) $lastWarehouseMovement->quantity_after, 'reserved' => (int) $lastWarehouseMovement->reserved_after, 'quarantined' => (int) $lastWarehouseMovement->quarantine_after],
                                'گردش‌های انبار، انتقال‌ها و رزروهای بعد از آخرین ثبت را بررسی کنید.'));
                        }

                        $allocationKey = $product->id.'|'.($entity['variant_id'] ?? 0).'|'.$stock->warehouse_id;
                        $allocated = (int) $reservedAllocations->get($allocationKey, 0);
                        if ($allocated !== $reserved) {
                            $issues->push($this->issue('high', 'reservation_mismatch', 'رزرو ثبت‌شده با تخصیص‌های سفارش برابر نیست', $subject, $reserved, $allocated, 'سفارش‌های باز، لغوها و تخصیص‌های انبار را تطبیق دهید.'));
                        }
                    }

                    $movementKey = $product->id.'|'.($entity['variant_id'] ?? 0);
                    $lastMovement = $latestMovements->get($movementKey);
                    if ($lastMovement && (int) $lastMovement->quantity_after !== $entity['quantity']) {
                        $issues->push($this->issue('high', 'movement_ledger_mismatch', 'آخرین مانده دفتر گردش با موجودی فعلی برابر نیست', $entity['label'], $entity['quantity'], (int) $lastMovement->quantity_after, 'گردش‌های پس از آخرین ثبت و تغییرات مستقیم موجودی را بررسی کنید.'));
                    }
                }
            }
        });

        return ['items' => $issues->values(), 'scanned_products' => $productCount, 'scanned_stocks' => $stockCount];
    }

    private function issue(string $severity, string $code, string $title, string $subject, mixed $current, mixed $expected, string $recommendation): array
    {
        return compact('severity', 'code', 'title', 'subject', 'current', 'expected', 'recommendation');
    }
}
