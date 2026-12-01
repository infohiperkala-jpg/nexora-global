<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    protected $fillable = ['folder_id','documentable_type','documentable_id','uploaded_by','title','original_name','storage_disk','storage_path','mime_type','extension','size_bytes','sha256','category','description','document_date','visibility','metadata'];
    protected function casts(): array { return ['size_bytes' => 'integer', 'document_date' => 'date', 'metadata' => 'array']; }
    public function folder(): BelongsTo { return $this->belongsTo(DocumentFolder::class, 'folder_id'); }
    public function uploader(): BelongsTo { return $this->belongsTo(User::class, 'uploaded_by'); }
}