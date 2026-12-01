<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CreditApplication extends Model
{
    protected $fillable = ['application_number','user_id','credit_product_id','requested_principal','requested_term_months','purpose','status','review_note','reviewed_by','reviewed_at'];
    protected function casts(): array { return ['requested_principal' => 'decimal:9', 'requested_term_months' => 'integer', 'reviewed_at' => 'datetime']; }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function product(): BelongsTo { return $this->belongsTo(CreditProduct::class, 'credit_product_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function contract(): HasOne { return $this->hasOne(CreditContract::class); }
}