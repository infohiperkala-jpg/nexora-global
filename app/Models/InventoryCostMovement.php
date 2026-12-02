<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class InventoryCostMovement extends Model
{
    protected static function booted(): void
    {
        $immutable = static function (): void {
            throw new RuntimeException('Inventory cost movements are immutable audit records.');
        };
        static::updating($immutable);
        static::deleting($immutable);
    }

    protected $fillable = [
        'warehouse_stock_movement_id', 'warehouse_stock_id', 'order_id', 'order_item_id',
        'accounting_journal_id', 'base_currency_code', 'quantity', 'average_unit_cost',
        'cost_of_goods_sold', 'quantity_before', 'quantity_after', 'value_before', 'value_after',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'average_unit_cost' => 'decimal:9',
            'cost_of_goods_sold' => 'decimal:9',
            'quantity_before' => 'integer',
            'quantity_after' => 'integer',
            'value_before' => 'decimal:9',
            'value_after' => 'decimal:9',
        ];
    }

    public function warehouseStock(): BelongsTo { return $this->belongsTo(WarehouseStock::class); }
    public function warehouseMovement(): BelongsTo { return $this->belongsTo(WarehouseStockMovement::class, 'warehouse_stock_movement_id'); }
    public function journal(): BelongsTo { return $this->belongsTo(AccountingJournal::class, 'accounting_journal_id'); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function orderItem(): BelongsTo { return $this->belongsTo(OrderItem::class); }
}
