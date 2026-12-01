<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class Supplier extends Model
{
    protected $fillable = ['store_id', 'name', 'code', 'email', 'phone', 'tax_reference', 'currency_code', 'address', 'is_active'];
    protected function casts(): array { return ['is_active' => 'boolean']; }
    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function purchaseOrders(): HasMany { return $this->hasMany(PurchaseOrder::class); }
}
