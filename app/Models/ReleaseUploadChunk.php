<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReleaseUploadChunk extends Model
{
    protected $fillable = ['release_upload_id', 'chunk_index', 'chunk_bytes', 'sha256', 'storage_path'];

    public function upload(): BelongsTo
    {
        return $this->belongsTo(ReleaseUpload::class, 'release_upload_id');
    }
}
