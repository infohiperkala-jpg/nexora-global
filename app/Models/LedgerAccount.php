<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerAccount extends Model
{
    protected $fillable = ['code', 'name', 'account_type', 'is_system', 'is_active'];
    protected function casts(): array { return ['is_system' => 'boolean', 'is_active' => 'boolean']; }
    public function entries(): HasMany { return $this->hasMany(LedgerEntry::class); }
}
