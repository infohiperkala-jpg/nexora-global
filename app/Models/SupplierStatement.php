<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use RuntimeException;

class SupplierStatement extends Model
{
    protected static function booted(): void
    {
        static::updating(function (self $statement): void {
            if ($statement->getOriginal('status') === 'completed') {
                throw new RuntimeException('Completed supplier statements are immutable.');
            }
        });
        static::deleting(function (self $statement): void {
            if ($statement->status === 'completed') {
                throw new RuntimeException('Completed supplier statements cannot be deleted.');
            }
        });
    }

    protected $fillable = ['supplier_id','statement_reference','currency_code','period_start','period_end','opening_balance','closing_balance','status','created_by','completed_by','completed_at'];
    protected function casts(): array
    {
        return ['period_start' => 'date','period_end' => 'date','opening_balance' => 'decimal:9','closing_balance' => 'decimal:9','completed_at' => 'datetime'];
    }

    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function lines(): HasMany { return $this->hasMany(SupplierStatementLine::class)->orderBy('transaction_date')->orderBy('id'); }
    public function import(): HasOne { return $this->hasOne(SupplierStatementImport::class, 'supplier_statement_id'); }
}
