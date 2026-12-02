<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryAdjustmentRequest extends Model
{
    protected $fillable = [
        'store_id', 'warehouse_id', 'product_id', 'product_variant_id',
        'expected_quantity', 'requested_quantity', 'reason', 'evidence_path',
        'status', 'requested_by', 'reviewed_by', 'review_note', 'reviewed_at', 'applied_at', 'accounting_journal_id',
    ];

    protected function casts(): array
    {
        return [
            'expected_quantity' => 'integer',
            'requested_quantity' => 'integer',
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function variant(): BelongsTo { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }
    public function accountingJournal(): BelongsTo { return $this->belongsTo(AccountingJournal::class, 'accounting_journal_id'); }
    public function requester(): BelongsTo { return $this->belongsTo(User::class, 'requested_by'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
}
