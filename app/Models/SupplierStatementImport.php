<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierStatementImport extends Model
{
    protected $fillable = [
        'supplier_id','supplier_statement_id','sha256','original_name','mime_type',
        'file_size','storage_path','imported_rows','imported_by',
    ];

    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function statement(): BelongsTo { return $this->belongsTo(SupplierStatement::class, 'supplier_statement_id'); }
    public function importer(): BelongsTo { return $this->belongsTo(User::class, 'imported_by'); }
}
