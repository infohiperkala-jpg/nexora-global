<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorFulfillment extends Model
{
    protected $fillable = [
        'order_id', 'store_id', 'status', 'carrier_name', 'tracking_code',
        'shipment_note', 'delivery_note', 'shipped_by', 'delivered_by',
        'shipped_at', 'delivered_at',
    ];

    protected function casts(): array
    {
        return ['shipped_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function shippedBy(): BelongsTo { return $this->belongsTo(User::class, 'shipped_by'); }
    public function deliveredBy(): BelongsTo { return $this->belongsTo(User::class, 'delivered_by'); }
}
