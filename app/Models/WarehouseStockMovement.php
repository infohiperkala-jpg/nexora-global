<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseStockMovement extends Model
{
    protected $fillable = ['warehouse_id', 'product_id', 'product_variant_id', 'transfer_id', 'movement_type', 'quantity_change', 'reserved_change', 'quantity_before', 'reserved_before', 'reserved_after', 'quarantine_change', 'quarantine_before', 'quarantine_after', 'quantity_after', 'actor_user_id', 'note'];
    protected function casts(): array { return ['quantity_change' => 'integer', 'quantity_before' => 'integer', 'quantity_after' => 'integer', 'reserved_change' => 'integer', 'reserved_before' => 'integer', 'reserved_after' => 'integer', 'quarantine_change' => 'integer', 'quarantine_before' => 'integer', 'quarantine_after' => 'integer']; }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }
    public function transfer(): BelongsTo { return $this->belongsTo(WarehouseTransfer::class, 'transfer_id'); }
}
