<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseCycleCountLine extends Model
{
    protected $fillable = ['cycle_count_id', 'product_id', 'product_variant_id', 'stock_key', 'expected_quantity', 'counted_quantity', 'variance'];

    protected function casts(): array { return ['expected_quantity' => 'integer', 'counted_quantity' => 'integer', 'variance' => 'integer']; }

    public function cycleCount(): BelongsTo { return $this->belongsTo(WarehouseCycleCount::class, 'cycle_count_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }
}
