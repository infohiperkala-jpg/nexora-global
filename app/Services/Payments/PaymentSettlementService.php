<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use App\Models\OrderStatusHistory;
use App\Models\PaymentAttempt;
use App\Models\PaymentWebhookEvent;
use App\Services\VendorFulfillmentService;
use App\Services\OrderWorkflowAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PaymentSettlementService
{
    public function settleVerifiedSuccess(PaymentAttempt $attempt, PaymentWebhookEvent $event, VendorFulfillmentService $fulfillments): void
    {
        DB::transaction(function () use ($attempt, $event, $fulfillments): void {
            $lockedEvent = PaymentWebhookEvent::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($lockedEvent->processing_status === 'processed') {
                return;
            }

            $payment = PaymentAttempt::query()->with('order')->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            $order = $payment->order()->lockForUpdate()->firstOrFail();

            if ($payment->status === 'succeeded' && $order->status === 'paid') {
                $fulfillments->createForPaidOrder($order);
                $lockedEvent->update(['processing_status' => 'processed', 'processed_at' => now()]);
                return;
            }
            if ($payment->status !== 'created' || $order->status !== 'pending_payment') {
                throw ValidationException::withMessages(['payment' => 'This payment cannot settle the current order state.']);
            }

            $amountMatches = $this->sameDecimal((string) $payment->amount, (string) $order->grand_total);
            if (! $amountMatches || $payment->currency_code !== $order->currency_code) {
                throw new RuntimeException('Verified provider amount or currency does not match the order.');
            }

            $clearing = LedgerAccount::query()->where('code', 'PAYMENT_CLEARING')->where('is_active', true)->firstOrFail();
            $liability = LedgerAccount::query()->where('code', 'CUSTOMER_ORDER_LIABILITY')->where('is_active', true)->firstOrFail();

            $ledger = LedgerTransaction::query()->create([
                'transaction_number' => 'LGR-'.strtoupper(Str::random(14)),
                'source_type' => PaymentAttempt::class,
                'source_id' => $payment->id,
                'description' => 'Verified payment for order '.$order->order_number,
                'posted_at' => now(),
            ]);
            $amount = $this->normalizeDecimal((string) $payment->amount);
            $ledger->entries()->createMany([
                ['ledger_account_id' => $clearing->id, 'currency_code' => $payment->currency_code, 'debit' => $amount, 'credit' => '0.000000000', 'memo' => 'Funds received by payment provider'],
                ['ledger_account_id' => $liability->id, 'currency_code' => $payment->currency_code, 'debit' => '0.000000000', 'credit' => $amount, 'memo' => 'Funds held pending fulfillment'],
            ]);

            $payment->update(['status' => 'succeeded', 'confirmed_at' => now()]);
            $order->update(['status' => 'paid']);
            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => 'pending_payment',
                'to_status' => 'paid',
                'actor_user_id' => null,
                'note' => 'Payment confirmed by a verified provider webhook.',
            ]);
            $lockedEvent->update(['processing_status' => 'processed', 'payment_attempt_id' => $payment->id, 'processed_at' => now()]);
            $fulfillments->createForPaidOrder($order);
            DB::afterCommit(fn () => app(OrderWorkflowAdapter::class)->sync($order->id, null, 'Payment confirmed by a verified provider webhook.'));
        }, 3);
    }

    private function sameDecimal(string $left, string $right): bool
    {
        return $this->normalizeDecimal($left) === $this->normalizeDecimal($right);
    }

    private function normalizeDecimal(string $value): string
    {
        if (! preg_match('/^\\d+(?:\\.\\d{1,9})?$/', $value)) {
            throw new RuntimeException('Invalid decimal amount.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (ltrim($whole, '0') ?: '0').'.'.str_pad($fraction, 9, '0');
    }
}
