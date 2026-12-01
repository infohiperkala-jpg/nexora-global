<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReceiptLine extends Model
{
    protected $fillable = ['purchase_receipt_id', 'purchase_order_line_id', 'received_quantity', 'currency_code', 'unit_cost', 'exchange_rate_to_base', 'base_unit_cost', 'base_line_value'];
    protected function casts(): array { return ['received_quantity' => 'integer', 'unit_cost' => 'decimal:9', 'exchange_rate_to_base' => 'decimal:12', 'base_unit_cost' => 'decimal:9', 'base_line_value' => 'decimal:9']; }
    public function receipt(): BelongsTo { return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id'); }
    public function purchaseOrderLine(): BelongsTo { return $this->belongsTo(PurchaseOrderLine::class); }
}
