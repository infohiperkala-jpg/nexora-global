<?php

declare(strict_types=1);

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;

class SalesInvoice extends Model
{
    protected $fillable = ['store_id', 'order_id', 'customer_id', 'document_type', 'status', 'invoice_number', 'currency_code', 'buyer_name', 'buyer_email', 'buyer_address', 'buyer_tax_number', 'seller_legal_name', 'seller_tax_number', 'seller_country_code', 'seller_address', 'subtotal', 'tax_total', 'grand_total', 'tax_status', 'issue_date', 'due_date', 'valid_until', 'issued_at', 'created_by', 'issued_by', 'notes', 'void_reason'];

    protected function casts(): array
    {
        return ['subtotal' => 'decimal:9', 'tax_total' => 'decimal:9', 'grand_total' => 'decimal:9', 'issue_date' => 'date', 'due_date' => 'date', 'valid_until' => 'date', 'issued_at' => 'datetime'];
    }

    public function store(): BelongsTo { return $this->belongsTo(Store::class); }
    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function customer(): BelongsTo { return $this->belongsTo(User::class, 'customer_id'); }
    public function lines(): HasMany { return $this->hasMany(SalesInvoiceLine::class); }
}
