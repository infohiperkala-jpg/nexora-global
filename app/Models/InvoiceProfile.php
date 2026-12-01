<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo as BelongsToRelation;

class InvoiceProfile extends Model
{
    protected $fillable = ['store_id', 'country_code', 'legal_name', 'tax_number', 'registered_address', 'invoice_prefix', 'next_invoice_number', 'official_enabled', 'tax_regime_reference', 'updated_by'];

    protected function casts(): array
    {
        return ['official_enabled' => 'boolean', 'next_invoice_number' => 'integer'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
