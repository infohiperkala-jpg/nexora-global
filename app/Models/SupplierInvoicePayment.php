<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class SupplierInvoicePayment extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $payment): void {
            if ($payment->getOriginal('status') === 'posted') {
                throw new RuntimeException('Posted supplier payments are immutable; use a reversal workflow.');
            }
        });
        static::deleting(function (self $payment): void {
            if ($payment->status === 'posted') {
                throw new RuntimeException('Posted supplier payments cannot be deleted.');
            }
        });
    }

    protected $fillable = ['supplier_invoice_id','bank_account_id','accounting_journal_id','payment_reference','payment_method','currency_code','amount','exchange_rate_to_base','base_amount','payment_date','status','recorded_by','posted_at'];
    protected function casts(): array
    {
        return ['amount' => 'decimal:9', 'exchange_rate_to_base' => 'decimal:12', 'base_amount' => 'decimal:9', 'payment_date' => 'date', 'posted_at' => 'datetime'];
    }

    public function invoice(): BelongsTo { return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_id'); }
    public function bankAccount(): BelongsTo { return $this->belongsTo(AccountingBankAccount::class, 'bank_account_id'); }
    public function journal(): BelongsTo { return $this->belongsTo(AccountingJournal::class, 'accounting_journal_id'); }
    public function documents(): HasMany { return $this->hasMany(Document::class, 'documentable_id')->where('documentable_type', 'supplier_invoice_payment')->orderBy('id'); }
}
