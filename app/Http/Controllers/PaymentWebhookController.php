<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\PaymentWebhookEvent;
use App\Services\Payments\PaymentGatewayRegistry;
use App\Services\Payments\PaymentSettlementService;
use App\Services\VendorFulfillmentService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class PaymentWebhookController extends Controller
{
    public function handle(Request $request, PaymentMethod $paymentMethod, PaymentGatewayRegistry $gateways, PaymentSettlementService $settlement, VendorFulfillmentService $fulfillments)
    {
        try {
            $gateway = $gateways->resolve($paymentMethod);
            $verified = $gateway->verifyWebhook($request, $paymentMethod);
            if (! is_array($verified) || ! isset($verified['event_id'], $verified['event_type'], $verified['provider_reference'], $verified['status'], $verified['amount'], $verified['currency_code']) ||
                ! is_string($verified['event_id']) || $verified['event_id'] === '' || strlen($verified['event_id']) > 190 ||
                ! is_string($verified['event_type']) || ! is_string($verified['provider_reference']) ||
                ! is_string($verified['status']) || ! is_string($verified['amount']) || ! is_string($verified['currency_code'])) {
                return response()->json(['accepted' => false], 400);
            }
            if (! in_array($verified['status'], ['succeeded', 'failed', 'cancelled'], true)) {
                return response()->json(['accepted' => false], 422);
            }

            $attempt = PaymentAttempt::query()
                ->where('payment_method_id', $paymentMethod->id)
                ->where('provider_reference', $verified['provider_reference'])
                ->first();
            if (! $attempt) {
                return response()->json(['accepted' => false], 404);
            }
            if ($attempt->currency_code !== strtoupper($verified['currency_code']) ||
                ! $this->sameDecimal((string) $attempt->amount, (string) $verified['amount'])) {
                throw new RuntimeException('Verified event amount or currency does not match the payment attempt.');
            }

            try {
                $event = PaymentWebhookEvent::query()->create([
                    'payment_method_id' => $paymentMethod->id,
                    'provider_event_id' => Str::limit((string) $verified['event_id'], 190, ''),
                    'event_type' => Str::limit((string) $verified['event_type'], 100, ''),
                    'processing_status' => 'received',
                    'payment_attempt_id' => $attempt->id,
                    'payload_hash' => hash('sha256', $request->getContent()),
                ]);
            } catch (QueryException) {
                $event = PaymentWebhookEvent::query()
                    ->where('payment_method_id', $paymentMethod->id)
                    ->where('provider_event_id', $verified['event_id'])
                    ->firstOrFail();
                if ($event->processing_status === 'processed') {
                    return response()->json(['accepted' => true, 'duplicate' => true]);
                }
            }

            if ($verified['status'] === 'succeeded') {
                $settlement->settleVerifiedSuccess($attempt, $event, $fulfillments);
            } else {
                DB::transaction(function () use ($attempt, $event, $verified): void {
                    $locked = PaymentAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
                    if ($locked->status === 'created') {
                        $locked->update(['status' => $verified['status']]);
                    }
                    $event->update(['processing_status' => 'processed', 'processed_at' => now()]);
                }, 3);
            }

            return response()->json(['accepted' => true]);
        } catch (Throwable $exception) {
            logger()->warning('Payment webhook rejected.', ['payment_method_id' => $paymentMethod->id, 'exception_class' => $exception::class]);
            return response()->json(['accepted' => false], 400);
        }
    }

    private function sameDecimal(string $left, string $right): bool
    {
        foreach ([$left, $right] as $value) {
            if (! preg_match('/^\d+(?:\.\d{1,9})?$/', $value)) {
                return false;
            }
        }
        [$leftWhole, $leftFraction] = array_pad(explode('.', $left, 2), 2, '');
        [$rightWhole, $rightFraction] = array_pad(explode('.', $right, 2), 2, '');
        $leftWhole = ltrim($leftWhole, '0') ?: '0';
        $rightWhole = ltrim($rightWhole, '0') ?: '0';
        return $leftWhole === $rightWhole && str_pad($leftFraction, 9, '0') === str_pad($rightFraction, 9, '0');
    }
}
