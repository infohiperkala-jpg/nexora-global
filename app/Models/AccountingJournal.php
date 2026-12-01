<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

class AccountingJournal extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $journal): void {
            if ($journal->getOriginal('status') === 'posted') {
                throw new RuntimeException('Posted journals are immutable; create a reversal journal.');
            }
        });
        static::deleting(function (self $journal): void {
            if ($journal->status === 'posted') {
                throw new RuntimeException('Posted journals cannot be deleted.');
            }
        });
    }

    protected $fillable = ['fiscal_year_id', 'period_id', 'journal_number', 'document_date', 'accounting_date', 'source_type', 'source_id', 'description', 'status', 'created_by', 'posted_by', 'posted_at', 'reversed_by_journal_id'];
    protected function casts(): array { return ['document_date' => 'date', 'accounting_date' => 'date', 'posted_at' => 'datetime']; }
    public function fiscalYear(): BelongsTo { return $this->belongsTo(AccountingFiscalYear::class, 'fiscal_year_id'); }
    public function period(): BelongsTo { return $this->belongsTo(AccountingPeriod::class, 'period_id'); }
    public function lines(): HasMany { return $this->hasMany(AccountingJournalLine::class, 'journal_id'); }
}
