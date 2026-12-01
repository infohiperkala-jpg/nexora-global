<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErpSyncLog extends Model
{
    public $timestamps = false;
    protected $fillable = ['erp_sync_job_id', 'event_code', 'details', 'created_at'];
    protected function casts(): array { return ['details' => 'array', 'created_at' => 'datetime']; }
    public function job(): BelongsTo { return $this->belongsTo(ErpSyncJob::class, 'erp_sync_job_id'); }
}
