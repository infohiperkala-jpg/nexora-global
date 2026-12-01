<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class ReleaseBackupPairVerification extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'file_archive_bytes' => 'integer',
            'database_archive_bytes' => 'integer',
            'database_content_bytes' => 'integer',
            'verified_at' => 'datetime',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ReleaseUpdatePlan::class, 'release_update_plan_id');
    }

    public function fileBackup(): BelongsTo
    {
        return $this->belongsTo(ReleaseBackup::class, 'file_backup_id');
    }

    public function databaseBackup(): BelongsTo
    {
        return $this->belongsTo(ReleaseDatabaseBackup::class, 'database_backup_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
