<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    protected $fillable = ['store_id', 'supplier_id', 'reference', 'status', 'currency_code', 'base_currency_code', 'exchange_rate_to_base', 'ordered_at', 'expected_at', 'note', 'created_by', 'approved_by', 'approved_at'];
    protected function casts(): array { return ['ordered_at' => 'date', 'expected_at' => 'date', 'approved_at' => 'datetime', 'exchange_rate_to_base' => 'decimal:12']; }
    public function supplier(): BelongsTo { return $this->belongsTo(Supplier::class); }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function lines(): HasMany { return $this->hasMany(PurchaseOrderLine::class); }
    public function receipts(): HasMany { return $this->hasMany(PurchaseReceipt::class); }
}
