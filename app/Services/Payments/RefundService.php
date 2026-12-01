<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\OrderItem;
use App\Models\OrderReturnRequest;
use App\Models\PaymentAttempt;
use App\Models\RefundAttempt;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class RefundService
{
    public function initiate(OrderReturnRequest $request, int $adminId, string $amount, string $idempotencyKey, RefundGatewayRegistry $gateways): RefundAttempt
    {
        $refund = DB::transaction(function () use ($request, $adminId, $amount, $idempotencyKey): RefundAttempt {
            $snapshot = OrderReturnRequest::query()->findOrFail($request->id);
            $item = OrderItem::query()->whereKey($snapshot->order_item_id)->lockForUpdate()->firstOrFail();
            $locked = OrderReturnRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['refund_pending', 'partially_refunded'], true)) {
                throw ValidationException::withMessages(['return' => 'Only return requests awaiting refund can be submitted to a provider.']);
            }

            $payment = PaymentAttempt::query()->where('order_id', $locked->order_id)
                ->where('status', 'succeeded')->orderByDesc('id')->lockForUpdate()->first();
            if (! $payment) {
                throw ValidationException::withMessages(['payment' => 'A verified successful payment is required.']);
            }

            $existing = RefundAttempt::query()->where('order_return_request_id', $locked->id)
                ->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            try {
                $normalized = DecimalAmount::normalize($amount);
                $lineCap = DecimalAmount::multiply((string) $item->unit_price, (string) $locked->quantity);
                if (DecimalAmount::compare($lineCap, (string) $item->line_total) > 0) {
                    $lineCap = DecimalAmount::normalize((string) $item->line_total);
                }
                if (DecimalAmount::compare($normalized, '0') <= 0 || DecimalAmount::compare($normalized, $lineCap) > 0 || DecimalAmount::compare($normalized, (string) $payment->amount) > 0) {
                    throw ValidationException::withMessages(['amount' => 'Refund amount must be positive and cannot exceed the returned quantity value.']);
                }
                $reserved = '0.000000000';
                $returnIds = OrderReturnRequest::query()->where('order_item_id', $item->id)->pluck('id');
                foreach (RefundAttempt::query()->whereIn('order_return_request_id', $returnIds)
                    ->whereIn('status', ['created', 'pending', 'requires_review', 'verified_pending_accounting', 'accounted'])->lockForUpdate()->pluck('amount') as $prior) {
                    $reserved = DecimalAmount::add($reserved, (string) $prior);
                }
                if (DecimalAmount::compare(DecimalAmount::add($reserved, $normalized), (string) $item->line_total) > 0) {
                    throw ValidationException::withMessages(['amount' => 'This refund would exceed the remaining refundable value for this order line.']);
                }
            } catch (\InvalidArgumentException) {
                throw ValidationException::withMessages(['amount' => 'Enter a valid amount with up to nine decimal places.']);
            }

            return RefundAttempt::query()->create([
                'order_return_request_id' => $locked->id,
                'payment_attempt_id' => $payment->id,
                'payment_method_id' => $payment->payment_method_id,
                'attempt_number' => 'RFD-'.strtoupper(Str::random(14)),
                'status' => 'created',
                'amount' => $normalized,
                'currency_code' => $payment->currency_code,
                'idempotency_key' => $idempotencyKey,
            ]);
        }, 3);

        if ($refund->provider_reference || $refund->status !== 'created') {
            return $refund;
        }

        try {
            $payment = $refund->paymentAttempt;
            $method = $refund->paymentMethod;
            $gateway = $gateways->resolve($method);
            $result = $gateway->createRefund($payment, $refund->returnRequest, $refund, $method);
            if (! is_string($result['provider_reference'] ?? null) || trim($result['provider_reference']) === '') {
                throw new \RuntimeException('The refund provider returned no reference.');
            }
            $refund->update(['provider_reference' => $result['provider_reference'], 'status' => 'pending']);
        } catch (Throwable $exception) {
            $refund->update(['status' => 'requires_review', 'failure_reason' => 'Provider refund outcome requires reconciliation.']);
            logger()->warning('Refund initialization requires reconciliation.', ['refund_attempt_id' => $refund->id, 'exception_class' => $exception::class]);
        }

        return $refund->fresh();
    }

    public function recordVerifiedEvent(RefundAttempt $refund, string $status): void
    {
        DB::transaction(function () use ($refund, $status): void {
            $locked = RefundAttempt::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['accounted', 'verified_pending_accounting'], true)) {
                return;
            }
            if (! in_array($locked->status, ['pending', 'requires_review'], true)) {
                throw ValidationException::withMessages(['refund' => 'This refund attempt cannot accept another settlement state.']);
            }
            if ($status === 'succeeded') {
                $locked->update(['status' => 'verified_pending_accounting', 'verified_at' => now()]);
            } elseif (in_array($status, ['failed', 'cancelled'], true)) {
                $locked->update(['status' => $status]);
            } else {
                throw ValidationException::withMessages(['refund' => 'Unsupported refund state.']);
            }
        }, 3);
    }
}
