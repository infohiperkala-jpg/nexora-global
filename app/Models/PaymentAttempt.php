<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentAttempt extends Model
{
    protected $fillable = ['order_id', 'payment_method_id', 'attempt_number', 'provider_reference', 'checkout_url', 'status', 'amount', 'currency_code', 'idempotency_key', 'failure_reason', 'expires_at', 'confirmed_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:9', 'expires_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function order(): BelongsTo { return $this->belongsTo(Order::class); }
    public function paymentMethod(): BelongsTo { return $this->belongsTo(PaymentMethod::class); }
    public function webhookEvents(): HasMany { return $this->hasMany(PaymentWebhookEvent::class); }
    public function refundAttempts(): HasMany { return $this->hasMany(RefundAttempt::class); }
}
