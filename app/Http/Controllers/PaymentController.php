<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentMethod;
use App\Services\Payments\PaymentGatewayRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class PaymentController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $order->load(['paymentAttempts.paymentMethod']);
        $methods = PaymentMethod::query()
            ->where('is_active', true)
            ->where('connection_status', 'connected')
            ->orderBy('name')
            ->get();

        return view('payments.show', compact('order', 'methods'));
    }

    public function create(Request $request, Order $order, PaymentGatewayRegistry $gateways): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $data = $request->validate([
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'idempotency_key' => ['required', 'uuid', 'size:36'],
        ]);

        $attempt = DB::transaction(function () use ($request, $order, $data): PaymentAttempt {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($lockedOrder->status !== 'pending_payment') {
                throw ValidationException::withMessages(['payment' => __('This order is not awaiting payment.')]);
            }
            $existing = PaymentAttempt::query()->where('order_id', $lockedOrder->id)->whereIn('status', ['created', 'requires_review'])->latest('id')->first();
            if ($existing) {
                return $existing;
            }
            $existing = PaymentAttempt::query()->where('order_id', $lockedOrder->id)->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
            $method = PaymentMethod::query()->whereKey($data['payment_method_id'])
                ->where('is_active', true)->where('connection_status', 'connected')->firstOrFail();

            return PaymentAttempt::query()->create([
                'order_id' => $lockedOrder->id,
                'payment_method_id' => $method->id,
                'attempt_number' => 'PAY-'.strtoupper(Str::random(14)),
                'status' => 'created',
                'amount' => $lockedOrder->grand_total,
                'currency_code' => $lockedOrder->currency_code,
                'idempotency_key' => $data['idempotency_key'],
            ]);
        }, 3);

        if ($attempt->provider_reference && $attempt->checkout_url) {
            return redirect()->away($attempt->checkout_url);
        }
        if ($attempt->status !== 'created') {
            return redirect()->route('payments.show', $order)->withErrors(['payment' => __('This payment attempt needs review. Do not retry payment until its status is reconciled.')]);
        }

        try {
            $method = $attempt->paymentMethod;
            $gateway = $gateways->resolve($method);
            $session = $gateway->createCheckout($attempt, $attempt->order, $method);
            if (! filter_var($session['checkout_url'] ?? null, FILTER_VALIDATE_URL) || parse_url($session['checkout_url'], PHP_URL_SCHEME) !== 'https' || empty($session['provider_reference'])) {
                throw new RuntimeException('The payment provider returned an invalid checkout session.');
            }
            $attempt->update([
                'provider_reference' => $session['provider_reference'],
                'checkout_url' => $session['checkout_url'],
                'expires_at' => $session['expires_at'] ?? null,
            ]);

            return redirect()->away($session['checkout_url']);
        } catch (Throwable $exception) {
            if ($attempt->status === 'created' && ! $attempt->provider_reference) {
                $attempt->update(['status' => 'requires_review', 'failure_reason' => 'Payment session outcome requires reconciliation.']);
            }

            logger()->warning('Payment session initialization requires review.', ['payment_attempt_id' => $attempt->id]);

            return redirect()->route('payments.show', $order)->withErrors([
                'payment' => __('The payment session could not be started. No payment was collected.'),
            ]);
        }
    }
}
