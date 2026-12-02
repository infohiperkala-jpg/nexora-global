<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseStock extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'product_variant_id', 'stock_key', 'quantity', 'reserved_quantity', 'quarantined_quantity', 'valuation_currency_code', 'average_unit_cost', 'inventory_value', 'last_valued_movement_id'];

    protected function casts(): array { return ['quantity' => 'integer', 'reserved_quantity' => 'integer', 'quarantined_quantity' => 'integer', 'average_unit_cost' => 'decimal:9', 'inventory_value' => 'decimal:9', 'last_valued_movement_id' => 'integer']; }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }
}
