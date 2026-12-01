<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class AccountingJournalLine extends Model
{
    protected $fillable = ['journal_id', 'account_id', 'currency_code', 'debit', 'credit', 'base_debit', 'base_credit', 'exchange_rate', 'description'];
    protected function casts(): array { return ['debit' => 'decimal:9', 'credit' => 'decimal:9', 'base_debit' => 'decimal:9', 'base_credit' => 'decimal:9', 'exchange_rate' => 'decimal:12']; }
    public function journal(): BelongsTo { return $this->belongsTo(AccountingJournal::class, 'journal_id'); }
    public function account(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'account_id'); }
}
