<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformCurrency extends Model
{
    protected $fillable = [
        'code', 'name', 'symbol', 'decimal_places', 'manual_rate_to_base',
        'rate_source', 'rate_updated_at', 'is_active', 'is_default',
    ];

    protected function casts(): array
    {
        return [
            'decimal_places' => 'integer',
            'manual_rate_to_base' => 'decimal:12',
            'rate_updated_at' => 'datetime',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }
}
