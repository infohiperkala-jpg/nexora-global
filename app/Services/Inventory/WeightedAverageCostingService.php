<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\InventoryValuationLayer;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptLine;
use App\Models\WarehouseStock;
use App\Support\DecimalAmount;
use Illuminate\Validation\ValidationException;

final class WeightedAverageCostingService
{
    private function rateAtCostPrecision(string $rate): string
    {
        $normalized = DecimalAmount::normalize($rate, 12);
        [$whole, $fraction] = explode('.', $normalized, 2);
        $rounded = $whole.'.'.substr($fraction, 0, 9);
        if ((int) $fraction[9] >= 5) {
            $rounded = DecimalAmount::add($rounded, '0.000000001', 9);
        }
        return $rounded;
    }

    public function apply(
        PurchaseReceipt $receipt,
        PurchaseReceiptLine $receiptLine,
        PurchaseOrderLine $orderLine,
        WarehouseStock $stock,
        int $quantityBefore,
        int $quantityAfter,
        int $actorId
    ): void {
        $order = $orderLine->purchaseOrder()->firstOrFail();
        $currency = strtoupper((string) $order->currency_code);
        $baseCurrency = strtoupper((string) $order->base_currency_code);
        $rate = (string) $order->exchange_rate_to_base;

        if ($baseCurrency === '' || $currency === '' || ! is_numeric($rate) || (float) $rate <= 0) {
            throw ValidationException::withMessages(['valuation' => 'A valid purchase currency, base currency and exchange-rate snapshot are required before goods can be valued.']);
        }

        $transactionUnitCost = DecimalAmount::normalize((string) $orderLine->unit_cost, 9);
        $baseUnitCost = DecimalAmount::multiply($transactionUnitCost, $this->rateAtCostPrecision($rate), 9);
        $baseTotalCost = DecimalAmount::multiply($baseUnitCost, (string) $receiptLine->received_quantity, 9);
        $valueBefore = DecimalAmount::normalize((string) ($stock->inventory_value ?? '0'), 9);
        if ($quantityBefore > 0 && $stock->valuation_currency_code === null) {
            throw ValidationException::withMessages(['valuation' => 'Opening warehouse stock has no cost basis. Record its opening valuation before receiving additional units.']);
        }

        if ($stock->valuation_currency_code !== null && $stock->valuation_currency_code !== $baseCurrency) {
            throw ValidationException::withMessages(['valuation' => 'This warehouse stock row uses a different base valuation currency. Resolve the currency migration before receiving more stock.']);
        }

        $valueAfter = DecimalAmount::add($valueBefore, $baseTotalCost, 9);
        $average = DecimalAmount::divideByInteger($valueAfter, $quantityAfter, 9);

        $stock->forceFill([
            'valuation_currency_code' => $baseCurrency,
            'inventory_value' => $valueAfter,
            'average_unit_cost' => $average,
        ])->save();

        $receiptLine->forceFill([
            'currency_code' => $currency,
            'unit_cost' => $transactionUnitCost,
            'exchange_rate_to_base' => DecimalAmount::normalize($rate, 12),
            'base_unit_cost' => $baseUnitCost,
            'base_line_value' => $baseTotalCost,
        ])->save();

        InventoryValuationLayer::query()->create([
            'warehouse_id' => $receipt->warehouse_id,
            'warehouse_stock_id' => $stock->id,
            'product_id' => $orderLine->product_id,
            'product_variant_id' => $orderLine->product_variant_id,
            'purchase_receipt_id' => $receipt->id,
            'purchase_receipt_line_id' => $receiptLine->id,
            'movement_type' => 'purchase_receipt',
            'quantity' => (int) $receiptLine->received_quantity,
            'currency_code' => $currency,
            'transaction_unit_cost' => $transactionUnitCost,
            'exchange_rate_to_base' => DecimalAmount::normalize($rate, 12),
            'base_currency_code' => $baseCurrency,
            'base_unit_cost' => $baseUnitCost,
            'base_total_cost' => $baseTotalCost,
            'quantity_before' => $quantityBefore,
            'quantity_after' => $quantityAfter,
            'value_before' => $valueBefore,
            'value_after' => $valueAfter,
            'average_unit_cost_after' => $average,
            'created_by' => $actorId,
        ]);
    }
}
