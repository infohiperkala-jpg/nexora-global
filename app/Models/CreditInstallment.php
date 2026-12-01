<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditInstallment extends Model
{
    protected $fillable = ['credit_contract_id','installment_number','due_date','principal_due','interest_due','total_due','principal_paid','interest_paid','status'];
    protected function casts(): array { return ['due_date' => 'date', 'principal_due' => 'decimal:9', 'interest_due' => 'decimal:9', 'total_due' => 'decimal:9', 'principal_paid' => 'decimal:9', 'interest_paid' => 'decimal:9']; }
    public function contract(): BelongsTo { return $this->belongsTo(CreditContract::class, 'credit_contract_id'); }
    public function transactions(): HasMany { return $this->hasMany(CreditTransaction::class, 'credit_installment_id'); }
}