<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditProduct extends Model
{
    protected $fillable = ['code','name','currency_code','minimum_principal','maximum_principal','monthly_interest_bps','maximum_term_months','loan_receivable_account_id','cash_account_id','interest_income_account_id','is_active','terms','created_by'];
    protected function casts(): array { return ['minimum_principal' => 'decimal:9', 'maximum_principal' => 'decimal:9', 'monthly_interest_bps' => 'integer', 'maximum_term_months' => 'integer', 'is_active' => 'boolean']; }
    public function loanReceivableAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'loan_receivable_account_id'); }
    public function cashAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'cash_account_id'); }
    public function interestIncomeAccount(): BelongsTo { return $this->belongsTo(AccountingAccount::class, 'interest_income_account_id'); }
    public function applications(): HasMany { return $this->hasMany(CreditApplication::class); }
    public function contracts(): HasMany { return $this->hasMany(CreditContract::class); }
}