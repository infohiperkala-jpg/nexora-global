<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use RuntimeException;

class InventoryValuationLayer extends Model
{
    protected static function booted(): void
    {
        $immutable = static function (): void {
            throw new RuntimeException('Inventory valuation layers are immutable audit records.');
        };
        static::updating($immutable);
        static::deleting($immutable);
    }

    protected $fillable = [
        'warehouse_id','warehouse_stock_id','product_id','product_variant_id','purchase_receipt_id',
        'purchase_receipt_line_id','movement_type','quantity','currency_code','transaction_unit_cost',
        'exchange_rate_to_base','base_currency_code','base_unit_cost','base_total_cost',
        'quantity_before','quantity_after','value_before','value_after','average_unit_cost_after','created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity'=>'integer','transaction_unit_cost'=>'decimal:9','exchange_rate_to_base'=>'decimal:12',
            'base_unit_cost'=>'decimal:9','base_total_cost'=>'decimal:9','quantity_before'=>'integer',
            'quantity_after'=>'integer','value_before'=>'decimal:9','value_after'=>'decimal:9',
            'average_unit_cost_after'=>'decimal:9',
        ];
    }

    public function receipt(): BelongsTo { return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id'); }
    public function warehouseStock(): BelongsTo { return $this->belongsTo(WarehouseStock::class); }
}
