<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class SupplierInvoiceLine extends Model
{
    protected static function booted(): void
    {
        $guard = static function (self $line): void {
            if ($line->invoice()->whereIn('status', ['matched', 'posted', 'void'])->exists()) {
                throw new RuntimeException('Matched supplier invoice lines are immutable.');
            }
        };
        static::saving($guard);
        static::deleting($guard);
    }

    protected $fillable = ['supplier_invoice_id','purchase_order_line_id','invoiced_quantity','unit_cost','line_subtotal'];
    protected function casts(): array { return ['invoiced_quantity'=>'integer','unit_cost'=>'decimal:9','line_subtotal'=>'decimal:9']; }
    public function invoice(): BelongsTo { return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_id'); }
    public function purchaseOrderLine(): BelongsTo { return $this->belongsTo(PurchaseOrderLine::class); }
    public function allocations(): HasMany { return $this->hasMany(SupplierInvoiceReceiptAllocation::class); }
}
