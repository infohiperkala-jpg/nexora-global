<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformLocale extends Model
{
    protected $fillable = ['code', 'native_name', 'english_name', 'is_active', 'is_default', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_default' => 'boolean'];
    }
}
