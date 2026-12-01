<?php

declare(strict_types=1);

namespace App\Contracts\Payments;

use App\Models\OrderReturnRequest;
use App\Models\PaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\RefundAttempt;
use Illuminate\Http\Request;

interface RefundGateway
{
    /** @return array{provider_reference:string} */
    public function createRefund(PaymentAttempt $payment, OrderReturnRequest $returnRequest, RefundAttempt $refund, PaymentMethod $method): array;

    /**
     * @return array{event_id:string,event_type:string,refund_reference:string,payment_reference:string,status:string,amount:string,currency_code:string}|null
     */
    public function verifyRefundWebhook(Request $request, PaymentMethod $method): ?array;
}
