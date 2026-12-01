<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class AccountingAccount extends Model
{
    protected $fillable = ['parent_id', 'code', 'name', 'account_class', 'normal_balance', 'level', 'allows_posting', 'is_system', 'is_active'];

    protected function casts(): array
    {
        return ['allows_posting' => 'boolean', 'is_system' => 'boolean', 'is_active' => 'boolean', 'level' => 'integer'];
    }

    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_id')->orderBy('code'); }
    public function journalLines(): HasMany { return $this->hasMany(AccountingJournalLine::class, 'account_id'); }
}
