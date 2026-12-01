<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'product_id', 'store_id', 'product_name', 'sku', 'quantity', 'unit_price', 'line_total', 'currency_code', 'inventory_reserved'];
    protected function casts(): array { return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:6', 'line_total' => 'decimal:9', 'inventory_reserved' => 'boolean']; }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
}
