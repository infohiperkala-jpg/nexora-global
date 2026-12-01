<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierStatementLine extends Model
{
    protected $fillable = ['supplier_statement_id','entry_type','transaction_date','external_reference','description','signed_amount','matched_supplier_invoice_id','matched_supplier_invoice_payment_id','matched_by','matched_at'];
    protected function casts(): array
    {
        return ['transaction_date' => 'date','signed_amount' => 'decimal:9','matched_at' => 'datetime'];
    }

    public function statement(): BelongsTo { return $this->belongsTo(SupplierStatement::class, 'supplier_statement_id'); }
    public function invoice(): BelongsTo { return $this->belongsTo(SupplierInvoice::class, 'matched_supplier_invoice_id'); }
    public function payment(): BelongsTo { return $this->belongsTo(SupplierInvoicePayment::class, 'matched_supplier_invoice_payment_id'); }
}
