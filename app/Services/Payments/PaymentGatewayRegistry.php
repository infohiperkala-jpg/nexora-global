<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Models\PaymentMethod;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

class PaymentGatewayRegistry
{
    public function __construct(private readonly Container $container) {}

    public function resolve(PaymentMethod $method): PaymentGateway
    {
        if (! $method->is_active || $method->connection_status !== 'connected') {
            throw new RuntimeException('This payment method is not connected.');
        }

        $class = config('payments.drivers.'.$method->driver);
        if (! is_string($class) || ! class_exists($class)) {
            throw new RuntimeException('No reviewed gateway driver is registered for this method.');
        }

        $gateway = $this->container->make($class);
        if (! $gateway instanceof PaymentGateway) {
            throw new RuntimeException('The configured gateway does not implement the payment contract.');
        }

        return $gateway;
    }
}
