<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $fillable = [
        'setting_key', 'group_name', 'setting_value', 'value_type', 'is_public',
    ];

    protected function casts(): array
    {
        return [
            'setting_value' => 'array',
            'is_public' => 'boolean',
        ];
    }

    public static function read(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('setting_key', $key)->first();

        if (!$setting) {
            return $default;
        }

        $value = $setting->setting_value;

        return is_array($value) && array_key_exists('value', $value)
            ? $value['value']
            : $default;
    }
}
