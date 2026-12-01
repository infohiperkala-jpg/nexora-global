<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class SupplierInvoiceReceiptAllocation extends Model
{
    protected $fillable = ['supplier_invoice_line_id','purchase_receipt_line_id','matched_quantity','grni_base_value'];
    protected function casts(): array { return ['matched_quantity'=>'integer','grni_base_value'=>'decimal:9']; }
    public function invoiceLine(): BelongsTo { return $this->belongsTo(SupplierInvoiceLine::class, 'supplier_invoice_line_id'); }
    public function receiptLine(): BelongsTo { return $this->belongsTo(PurchaseReceiptLine::class, 'purchase_receipt_line_id'); }
    protected static function booted(): void
    {
        static::creating(function (self $allocation): void {
            $invoiceLine = SupplierInvoiceLine::query()->with('invoice')->findOrFail($allocation->supplier_invoice_line_id);
            if (! $invoiceLine->invoice || $invoiceLine->invoice->status !== 'draft') {
                throw new RuntimeException('Allocations can only be created while the supplier invoice is a draft.');
            }
        });
        $guard = static function (): never { throw new RuntimeException('Supplier invoice receipt allocations are immutable.'); };
        static::updating($guard);
        static::deleting($guard);
    }
}
