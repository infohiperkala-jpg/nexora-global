<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Contracts\Payments\RefundGateway;
use App\Models\PaymentMethod;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

class RefundGatewayRegistry
{
    public function __construct(private readonly Container $container) {}

    public function resolve(PaymentMethod $method): RefundGateway
    {
        if (! $method->is_active || $method->connection_status !== 'connected') {
            throw new RuntimeException('This payment method is not connected.');
        }

        $class = config('payments.drivers.'.$method->driver);
        if (! is_string($class) || ! class_exists($class)) {
            throw new RuntimeException('No reviewed payment driver is registered for this method.');
        }

        $gateway = $this->container->make($class);
        if (! $gateway instanceof PaymentGateway || ! $gateway instanceof RefundGateway) {
            throw new RuntimeException('The configured driver does not implement the refund contract.');
        }

        return $gateway;
    }
}
