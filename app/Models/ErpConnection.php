<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ErpConnection extends Model
{
    protected $fillable = ['code', 'provider_code', 'name', 'base_url', 'api_version', 'company_identifier', 'status', 'credentials', 'settings', 'last_verified_at', 'last_error_code', 'last_error_at'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'settings' => 'array', 'last_verified_at' => 'datetime', 'last_error_at' => 'datetime'];
    }

    public function mappings(): HasMany { return $this->hasMany(ErpEntityMapping::class); }
    public function jobs(): HasMany { return $this->hasMany(ErpSyncJob::class); }
}
