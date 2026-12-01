<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditTransaction extends Model
{
    protected $fillable = ['transaction_number','credit_contract_id','credit_installment_id','transaction_type','amount','currency_code','external_reference','status','note','recorded_by','verified_by','verified_at'];
    protected function casts(): array { return ['amount' => 'decimal:9', 'verified_at' => 'datetime']; }
    public function contract(): BelongsTo { return $this->belongsTo(CreditContract::class, 'credit_contract_id'); }
    public function installment(): BelongsTo { return $this->belongsTo(CreditInstallment::class, 'credit_installment_id'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
    public function verifier(): BelongsTo { return $this->belongsTo(User::class, 'verified_by'); }
}