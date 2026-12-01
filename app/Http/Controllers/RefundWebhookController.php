<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PaymentMethod;
use App\Models\RefundAttempt;
use App\Models\RefundWebhookEvent;
use App\Services\Payments\RefundGatewayRegistry;
use App\Services\Payments\RefundService;
use App\Support\DecimalAmount;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class RefundWebhookController extends Controller
{
    public function handle(Request $request, PaymentMethod $paymentMethod, RefundGatewayRegistry $gateways, RefundService $refunds)
    {
        try {
            $gateway = $gateways->resolve($paymentMethod);
            $verified = $gateway->verifyRefundWebhook($request, $paymentMethod);
            if (! is_array($verified) || ! is_string($verified['event_id'] ?? null) || $verified['event_id'] === '' ||
                ! is_string($verified['refund_reference'] ?? null) || ! is_string($verified['payment_reference'] ?? null) ||
                ! is_string($verified['status'] ?? null) || ! is_string($verified['amount'] ?? null) ||
                ! is_string($verified['currency_code'] ?? null) || ! is_string($verified['event_type'] ?? null) ||
                strlen($verified['event_id']) > 190) {
                return response()->json(['accepted' => false], 400);
            }
            if (! in_array($verified['status'], ['succeeded', 'failed', 'cancelled'], true)) {
                return response()->json(['accepted' => false], 422);
            }

            $refund = RefundAttempt::query()
                ->where('payment_method_id', $paymentMethod->id)
                ->where('provider_reference', $verified['refund_reference'])
                ->with('paymentAttempt')
                ->first();
            if (! $refund || $refund->paymentAttempt->provider_reference !== $verified['payment_reference']) {
                return response()->json(['accepted' => false], 404);
            }
            if ($refund->currency_code !== strtoupper($verified['currency_code']) ||
                DecimalAmount::compare((string) $refund->amount, $verified['amount']) !== 0) {
                throw new \RuntimeException('Verified refund amount or currency does not match the refund attempt.');
            }

            try {
                $event = RefundWebhookEvent::query()->create([
                    'payment_method_id' => $paymentMethod->id,
                    'refund_attempt_id' => $refund->id,
                    'provider_event_id' => Str::limit($verified['event_id'], 190, ''),
                    'event_type' => Str::limit($verified['event_type'], 100, ''),
                    'processing_status' => 'received',
                    'payload_hash' => hash('sha256', $request->getContent()),
                ]);
            } catch (QueryException) {
                $event = RefundWebhookEvent::query()
                    ->where('payment_method_id', $paymentMethod->id)
                    ->where('provider_event_id', $verified['event_id'])
                    ->firstOrFail();
                if ($event->processing_status === 'processed') {
                    return response()->json(['accepted' => true, 'duplicate' => true]);
                }
            }

            $refunds->recordVerifiedEvent($refund, $verified['status']);
            $event->update(['processing_status' => 'processed', 'processed_at' => now()]);

            return response()->json(['accepted' => true, 'accounting' => 'pending_review']);
        } catch (Throwable $exception) {
            logger()->warning('Refund webhook requires review.', ['payment_method_id' => $paymentMethod->id, 'exception_class' => $exception::class]);
            return response()->json(['accepted' => false], 400);
        }
    }
}
