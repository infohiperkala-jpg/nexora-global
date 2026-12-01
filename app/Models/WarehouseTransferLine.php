<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseTransferLine extends Model
{
    protected $fillable = ['transfer_id', 'product_id', 'product_variant_id', 'stock_key', 'quantity'];
    protected function casts(): array { return ['quantity' => 'integer']; }
    public function transfer(): BelongsTo { return $this->belongsTo(WarehouseTransfer::class, 'transfer_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }
}
