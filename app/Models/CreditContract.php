<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditContract extends Model
{
    protected $fillable = ['contract_number','credit_application_id','user_id','credit_product_id','loan_receivable_account_id','cash_account_id','interest_income_account_id','currency_code','principal_amount','monthly_interest_bps_snapshot','total_interest','total_due','term_months','first_due_date','status','approved_by','approved_at','disbursed_by','disbursed_at'];
    protected function casts(): array { return ['principal_amount' => 'decimal:9', 'monthly_interest_bps_snapshot' => 'decimal:4', 'total_interest' => 'decimal:9', 'total_due' => 'decimal:9', 'term_months' => 'integer', 'first_due_date' => 'date', 'approved_at' => 'datetime', 'disbursed_at' => 'datetime']; }
    public function application(): BelongsTo { return $this->belongsTo(CreditApplication::class, 'credit_application_id'); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function product(): BelongsTo { return $this->belongsTo(CreditProduct::class, 'credit_product_id'); }
    public function installments(): HasMany { return $this->hasMany(CreditInstallment::class, 'credit_contract_id')->orderBy('installment_number'); }
    public function transactions(): HasMany { return $this->hasMany(CreditTransaction::class, 'credit_contract_id')->latest(); }
}