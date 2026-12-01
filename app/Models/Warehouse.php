<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    protected $fillable = ['store_id', 'code', 'name', 'country_code', 'city', 'address', 'timezone', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function stocks(): HasMany { return $this->hasMany(WarehouseStock::class); }
    public function sourceTransfers(): HasMany { return $this->hasMany(WarehouseTransfer::class, 'source_warehouse_id'); }
    public function destinationTransfers(): HasMany { return $this->hasMany(WarehouseTransfer::class, 'destination_warehouse_id'); }
}
