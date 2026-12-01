<?php

declare(strict_types=1);

namespace App\Contracts\Payments;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentMethod;
use Illuminate\Http\Request;

interface PaymentGateway
{
    /**
     * Create a provider-side checkout session. Return only provider-issued references and URLs.
     *
     * @return array{provider_reference:string,checkout_url:string,expires_at?:\DateTimeInterface|null}
     */
    public function createCheckout(PaymentAttempt $attempt, Order $order, PaymentMethod $method): array;

    /**
     * Verify the provider signature and normalize a webhook event.
     * Return null for invalid signatures or unsupported event payloads.
     *
     * @return array{event_id:string,event_type:string,provider_reference:string,status:string,amount:string,currency_code:string}|null
     */
    public function verifyWebhook(Request $request, PaymentMethod $method): ?array;
}
