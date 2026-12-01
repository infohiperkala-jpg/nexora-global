<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    protected $fillable = ['code', 'name', 'driver', 'connection_status', 'is_active', 'credentials', 'settings'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'credentials' => 'encrypted:array', 'settings' => 'array'];
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }
}
