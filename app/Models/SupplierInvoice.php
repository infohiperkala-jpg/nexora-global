<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class SupplierInvoice extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $invoice): void {
            if (in_array($invoice->getOriginal('status'), ['matched', 'posted', 'void'], true)) {
                $allowed = ['status', 'accounting_journal_id', 'matched_grni_base_total', 'invoice_base_total', 'price_variance_base_total', 'matched_by', 'matched_at', 'posted_by', 'posted_at', 'void_reason', 'updated_at'];
                if (array_diff(array_keys($invoice->getDirty()), $allowed) !== []) {
                    throw new RuntimeException('Matched supplier invoice snapshots are immutable.');
                }
            }
        });
        static::deleting(function (self $invoice): void {
            if (in_array($invoice->status, ['matched', 'posted', 'void'], true)) {
                throw new RuntimeException('Matched supplier invoices cannot be deleted.');
            }
        });
    }

    protected $fillable = ['store_id','supplier_id','purchase_order_id','supplier_invoice_number','status','currency_code','invoice_date','due_date','exchange_rate_to_base','subtotal','tax_total','grand_total','matched_grni_base_total','invoice_base_total','price_variance_base_total','tax_status','accounting_journal_id','created_by','matched_by','matched_at','posted_by','posted_at','void_reason'];
    protected function casts(): array { return ['invoice_date'=>'date','due_date'=>'date','exchange_rate_to_base'=>'decimal:12','subtotal'=>'decimal:9','tax_total'=>'decimal:9','grand_total'=>'decimal:9','matched_grni_base_total'=>'decimal:9','invoice_base_total'=>'decimal:9','price_variance_base_total'=>'decimal:9','matched_at'=>'datetime','posted_at'=>'datetime']; }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function purchaseOrder(): BelongsTo { return $this->belongsTo(PurchaseOrder::class); }
    public function lines(): HasMany { return $this->hasMany(SupplierInvoiceLine::class); }
    public function journal(): BelongsTo { return $this->belongsTo(AccountingJournal::class, 'accounting_journal_id'); }
    public function payments(): HasMany { return $this->hasMany(SupplierInvoicePayment::class, 'supplier_invoice_id')->orderBy('payment_date')->orderBy('id'); }
}
