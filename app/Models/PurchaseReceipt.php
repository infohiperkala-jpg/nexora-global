<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class PurchaseReceipt extends Model
{
    protected $fillable = ['store_id', 'purchase_order_id', 'warehouse_id', 'reference', 'status', 'received_at', 'note', 'created_by', 'posted_by', 'posted_at'];
    protected function casts(): array { return ['received_at' => 'date', 'posted_at' => 'datetime']; }
    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function lines(): HasMany { return $this->hasMany(PurchaseReceiptLine::class); }
}
