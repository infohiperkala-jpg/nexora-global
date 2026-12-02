<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'product_id', 'store_id', 'product_name', 'product_variant_id', 'variant_name', 'variant_options', 'sku', 'quantity', 'unit_price', 'line_total', 'currency_code', 'inventory_reserved'];
    protected function casts(): array { return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:6', 'line_total' => 'decimal:9', 'inventory_reserved' => 'boolean', 'variant_options' => 'array']; }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function warehouseAllocations(): HasMany { return $this->hasMany(OrderItemWarehouseAllocation::class); }
}
