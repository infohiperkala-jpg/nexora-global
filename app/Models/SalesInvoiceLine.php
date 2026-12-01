<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesInvoiceLine extends Model
{
    protected static function booted(): void
    {
        $guard = function (self $line): void {
            if ($line->invoice()->whereIn('status', ['issued', 'void'])->exists()) {
                throw new LogicException('Lines of issued invoices are immutable.');
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }

    protected $fillable = ['sales_invoice_id', 'order_item_id', 'description', 'sku', 'quantity', 'unit_price', 'line_subtotal', 'tax_rate', 'tax_amount', 'line_total', 'tax_code'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:9', 'line_subtotal' => 'decimal:9', 'tax_rate' => 'decimal:6', 'tax_amount' => 'decimal:9', 'line_total' => 'decimal:9'];
    }

    public function invoice(): BelongsTo { return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id'); }
}
