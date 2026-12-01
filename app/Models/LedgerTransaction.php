<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LedgerTransaction extends Model
{
    protected $fillable = ['transaction_number', 'source_type', 'source_id', 'description', 'posted_at'];
    protected function casts(): array { return ['posted_at' => 'datetime']; }
    public function entries(): HasMany { return $this->hasMany(LedgerEntry::class); }
}
