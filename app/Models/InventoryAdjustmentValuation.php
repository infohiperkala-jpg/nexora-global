<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use RuntimeException;

class InventoryAdjustmentValuation extends Model
{
    protected static function booted(): void
    {
        $immutable = static function (): void {
            throw new RuntimeException('Inventory adjustment valuation records are immutable audit records.');
        };
        static::updating($immutable);
        static::deleting($immutable);
    }

    protected $fillable = [
        'inventory_adjustment_request_id', 'warehouse_stock_id', 'accounting_journal_id',
        'base_currency_code', 'average_unit_cost', 'quantity_before', 'quantity_after',
        'value_before', 'value_change', 'value_after',
    ];

    protected function casts(): array
    {
        return [
            'average_unit_cost' => 'decimal:9',
            'quantity_before' => 'integer',
            'quantity_after' => 'integer',
            'value_before' => 'decimal:9',
            'value_change' => 'decimal:9',
            'value_after' => 'decimal:9',
        ];
    }

    public function request(): BelongsTo { return $this->belongsTo(InventoryAdjustmentRequest::class, 'inventory_adjustment_request_id'); }
    public function warehouseStock(): BelongsTo { return $this->belongsTo(WarehouseStock::class); }
    public function journal(): BelongsTo { return $this->belongsTo(AccountingJournal::class, 'accounting_journal_id'); }
}
