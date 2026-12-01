<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = ['order_number', 'user_id', 'currency_code', 'status', 'subtotal', 'shipping_total', 'tax_total', 'grand_total', 'idempotency_key', 'placed_at', 'cancelled_at'];
    protected function casts(): array { return ['subtotal' => 'decimal:9', 'shipping_total' => 'decimal:6', 'tax_total' => 'decimal:6', 'grand_total' => 'decimal:9', 'placed_at' => 'datetime', 'cancelled_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function items(): HasMany { return $this->hasMany(OrderItem::class); }
    public function statusHistory(): HasMany { return $this->hasMany(OrderStatusHistory::class); }
    public function paymentAttempts(): HasMany { return $this->hasMany(PaymentAttempt::class); }
    public function fulfillments(): HasMany { return $this->hasMany(VendorFulfillment::class); }
    public function returnRequests(): HasMany { return $this->hasMany(OrderReturnRequest::class); }
}
