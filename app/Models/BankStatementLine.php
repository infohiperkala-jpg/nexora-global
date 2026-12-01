<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankStatementLine extends Model
{
    protected $fillable = ['bank_reconciliation_id', 'import_batch_id', 'source_fingerprint', 'transaction_date', 'bank_reference', 'description', 'signed_amount', 'matched_journal_line_id', 'matched_by', 'matched_at'];

    protected function casts(): array
    {
        return ['transaction_date' => 'date', 'signed_amount' => 'decimal:9', 'matched_at' => 'datetime'];
    }

    public function reconciliation(): BelongsTo
    {
        return $this->belongsTo(BankReconciliation::class, 'bank_reconciliation_id');
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(BankStatementImport::class, 'import_batch_id');
    }

    public function matchedJournalLine(): BelongsTo
    {
        return $this->belongsTo(AccountingJournalLine::class, 'matched_journal_line_id');
    }
}
