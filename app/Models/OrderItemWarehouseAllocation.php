<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItemWarehouseAllocation extends Model
{
    protected $fillable = ['order_item_id', 'warehouse_id', 'quantity', 'status', 'reserved_at', 'shipped_at', 'released_at'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'reserved_at' => 'datetime', 'shipped_at' => 'datetime', 'released_at' => 'datetime'];
    }

    public function orderItem(): BelongsTo { return $this->belongsTo(OrderItem::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
}
