<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ErpSyncJob extends Model
{
    protected $fillable = ['erp_connection_id', 'operation', 'entity_type', 'local_key', 'idempotency_key', 'payload', 'payload_sha256', 'status', 'attempt_count', 'external_reference', 'response_summary', 'last_error_code', 'last_error_message', 'requested_by', 'started_at', 'completed_at'];
    protected function casts(): array { return ['payload' => 'array', 'response_summary' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime']; }
    public function connection(): BelongsTo { return $this->belongsTo(ErpConnection::class, 'erp_connection_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function logs(): HasMany { return $this->hasMany(ErpSyncLog::class); }
}
