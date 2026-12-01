<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseTransfer extends Model
{
    protected $fillable = ['store_id', 'source_warehouse_id', 'destination_warehouse_id', 'reference', 'status', 'note', 'created_by', 'dispatched_by', 'received_by', 'dispatched_at', 'received_at'];

    protected function casts(): array { return ['dispatched_at' => 'datetime', 'received_at' => 'datetime']; }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function source(): BelongsTo { return $this->belongsTo(Warehouse::class, 'source_warehouse_id'); }
    public function destination(): BelongsTo { return $this->belongsTo(Warehouse::class, 'destination_warehouse_id'); }
    public function lines(): HasMany { return $this->hasMany(WarehouseTransferLine::class, 'transfer_id'); }
}
