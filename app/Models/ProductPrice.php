<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPrice extends Model
{
    protected $fillable = [
        'product_id', 'currency_code', 'amount', 'compare_at_amount',
        'minimum_order_quantity', 'quantity_step', 'min_lead_time_days',
        'max_lead_time_days', 'is_default',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:6',
            'compare_at_amount' => 'decimal:6',
            'minimum_order_quantity' => 'decimal:3',
            'quantity_step' => 'decimal:3',
            'is_default' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
