<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReleaseDatabaseBackup extends Model
{
    protected $fillable = [
        'backup_uuid', 'release_update_plan_id', 'created_by', 'status',
        'storage_path', 'archive_sha256', 'content_sha256', 'archive_bytes',
        'content_bytes', 'table_count', 'row_count', 'manifest', 'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'archive_bytes' => 'integer',
            'content_bytes' => 'integer',
            'table_count' => 'integer',
            'row_count' => 'integer',
            'manifest' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ReleaseUpdatePlan::class, 'release_update_plan_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
