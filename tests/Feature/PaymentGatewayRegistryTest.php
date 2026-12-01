<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PaymentMethod;
use App\Services\Payments\PaymentGatewayRegistry;
use RuntimeException;
use Tests\TestCase;

class PaymentGatewayRegistryTest extends TestCase
{
    public function test_unconnected_payment_method_cannot_resolve_a_gateway(): void
    {
        $method = new PaymentMethod([
            'code' => 'example-provider',
            'name' => 'Example Provider',
            'driver' => 'example',
            'connection_status' => 'not_connected',
            'is_active' => false,
        ]);

        $this->expectException(RuntimeException::class);
        app(PaymentGatewayRegistry::class)->resolve($method);
    }

    public function test_connected_method_without_a_registered_driver_is_rejected(): void
    {
        config(['payments.drivers' => []]);
        $method = new PaymentMethod([
            'code' => 'unregistered-provider',
            'name' => 'Unregistered Provider',
            'driver' => 'unregistered',
            'connection_status' => 'connected',
            'is_active' => true,
        ]);

        $this->expectException(RuntimeException::class);
        app(PaymentGatewayRegistry::class)->resolve($method);
    }
}
