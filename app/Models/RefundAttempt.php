<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RefundAttempt extends Model
{
    protected $fillable = ['order_return_request_id', 'payment_attempt_id', 'payment_method_id', 'attempt_number', 'provider_reference', 'status', 'amount', 'currency_code', 'idempotency_key', 'failure_reason', 'verified_at', 'accounted_at', 'ledger_transaction_id', 'vendor_component', 'commission_component'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:9', 'verified_at' => 'datetime', 'accounted_at' => 'datetime', 'vendor_component' => 'decimal:9', 'commission_component' => 'decimal:9'];
    }

    public function returnRequest(): BelongsTo { return $this->belongsTo(OrderReturnRequest::class, 'order_return_request_id'); }
    public function paymentAttempt(): BelongsTo { return $this->belongsTo(PaymentAttempt::class); }
    public function paymentMethod(): BelongsTo { return $this->belongsTo(PaymentMethod::class); }
    public function webhookEvents(): HasMany { return $this->hasMany(RefundWebhookEvent::class); }
    public function ledgerTransaction(): BelongsTo { return $this->belongsTo(LedgerTransaction::class); }
}
