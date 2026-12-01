<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseCycleCount extends Model
{
    protected $fillable = ['store_id', 'warehouse_id', 'reference', 'status', 'note', 'created_by', 'completed_by', 'completed_at'];

    protected function casts(): array { return ['completed_at' => 'datetime']; }

    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function lines(): HasMany { return $this->hasMany(WarehouseCycleCountLine::class, 'cycle_count_id'); }
}
