<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReleaseUpload extends Model
{
    protected $fillable = [
        'upload_uuid', 'uploaded_by', 'status', 'original_name', 'total_bytes',
        'chunk_bytes', 'chunk_count', 'received_chunks', 'received_bytes',
        'expected_sha256', 'archive_path', 'extraction_path', 'verified_manifest', 'expires_at', 'verified_at', 'extracted_at',
    ];

    protected function casts(): array
    {
        return [
            'total_bytes' => 'integer',
            'chunk_bytes' => 'integer',
            'chunk_count' => 'integer',
            'received_chunks' => 'integer',
            'received_bytes' => 'integer',
            'verified_manifest' => 'array',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'extracted_at' => 'datetime',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(ReleaseUploadChunk::class);
    }
}
