<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ReleaseUpdatePlan extends Model
{
    protected $fillable = [
        'plan_uuid', 'release_upload_id', 'created_by', 'status', 'release_id',
        'release_version', 'manifest_sha256', 'preview_sha256', 'summary', 'preview',
        'expires_at', 'validated_at', 'stale_at',
    ];

    protected function casts(): array
    {
        return [
            'summary' => 'array',
            'preview' => 'array',
            'expires_at' => 'datetime',
            'validated_at' => 'datetime',
            'stale_at' => 'datetime',
        ];
    }

    public function upload(): BelongsTo
    {
        return $this->belongsTo(ReleaseUpload::class, 'release_upload_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function backup(): HasOne
    {
        return $this->hasOne(ReleaseBackup::class, 'release_update_plan_id');
    }

    public function databaseBackup(): HasOne
    {
        return $this->hasOne(ReleaseDatabaseBackup::class, 'release_update_plan_id');
    }

    public function backupPairVerification(): HasOne
    {
        return $this->hasOne(ReleaseBackupPairVerification::class, 'release_update_plan_id');
    }
}
