<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturnRequest extends Model
{
    protected $fillable = [
        'request_number', 'order_id', 'order_item_id', 'user_id', 'quantity',
        'reason_code', 'buyer_note', 'status', 'admin_note', 'reviewed_by',
        'reviewed_at', 'received_at', 'inventory_disposition', 'inventory_warehouse_id', 'inventory_processed_at', 'inventory_note',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'reviewed_at' => 'datetime', 'received_at' => 'datetime', 'inventory_processed_at' => 'datetime'];
    }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function orderItem(): BelongsTo { return $this->belongsTo(OrderItem::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function inventoryWarehouse(): BelongsTo { return $this->belongsTo(Warehouse::class, 'inventory_warehouse_id'); }
    public function refundAttempts(): HasMany { return $this->hasMany(RefundAttempt::class); }
}
