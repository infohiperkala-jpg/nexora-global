<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class AccountingPeriod extends Model
{
    protected $fillable = ['fiscal_year_id', 'code', 'name', 'starts_on', 'ends_on', 'status', 'closed_at', 'closed_by'];
    protected function casts(): array { return ['starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime']; }
    public function fiscalYear(): BelongsTo { return $this->belongsTo(AccountingFiscalYear::class, 'fiscal_year_id'); }
    public function journals(): HasMany { return $this->hasMany(AccountingJournal::class, 'period_id'); }
}
