<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankReconciliation extends Model
{
    protected $fillable = ['bank_account_id', 'statement_date', 'statement_ending_balance', 'currency_code', 'status', 'created_by', 'completed_by', 'completed_at'];

    protected function casts(): array
    {
        return ['statement_date' => 'date', 'statement_ending_balance' => 'decimal:9', 'completed_at' => 'datetime'];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(AccountingBankAccount::class, 'bank_account_id');
    }

    public function imports(): HasMany
    {
        return $this->hasMany(BankStatementImport::class, 'bank_reconciliation_id')->latest();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class, 'bank_reconciliation_id')->orderBy('transaction_date')->orderBy('id');
    }
}
