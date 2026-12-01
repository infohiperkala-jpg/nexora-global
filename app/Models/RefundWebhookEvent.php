<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundWebhookEvent extends Model
{
    protected $fillable = ['payment_method_id', 'refund_attempt_id', 'provider_event_id', 'event_type', 'processing_status', 'payload_hash', 'failure_reason', 'processed_at'];

    protected function casts(): array { return ['processed_at' => 'datetime']; }

    public function paymentMethod(): BelongsTo { return $this->belongsTo(PaymentMethod::class); }
    public function refundAttempt(): BelongsTo { return $this->belongsTo(RefundAttempt::class); }
}
