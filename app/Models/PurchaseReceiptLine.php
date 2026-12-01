<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class PurchaseReceiptLine extends Model
{
    protected $fillable = ['purchase_receipt_id', 'purchase_order_line_id', 'received_quantity'];
    protected function casts(): array { return ['received_quantity' => 'integer']; }
    public function receipt(): BelongsTo { return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id'); }
    public function purchaseOrderLine(): BelongsTo { return $this->belongsTo(PurchaseOrderLine::class); }
}
