<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErpEntityMapping extends Model
{
    protected $fillable = ['erp_connection_id', 'entity_type', 'local_key', 'external_key', 'metadata'];
    protected function casts(): array { return ['metadata' => 'array']; }
    public function connection(): BelongsTo { return $this->belongsTo(ErpConnection::class, 'erp_connection_id'); }
}
