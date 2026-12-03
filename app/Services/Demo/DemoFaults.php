<?php

namespace App\Services\Demo;

use InvalidArgumentException;
use RuntimeException;

/**
 * Small pieces of deliberately failing application code used by the demo client page.
 * The exceptions are real: they are thrown, caught by the demo controller and reported with their genuine trace.
 */
class DemoFaults
{
    public const KINDS = ['payment', 'inventory', 'validation'];

    public function raise(string $kind, int $orderId): never
    {
        match ($kind) {
            'inventory' => $this->reserveStock($orderId),
            'validation' => $this->parseCoupon($orderId),
            default => $this->chargeCard($orderId),
        };
    }

    private function chargeCard(int $orderId): never
    {
        $this->gatewayRequest($orderId);
    }

    private function gatewayRequest(int $orderId): never
    {
        throw new PaymentGatewayTimeout("Charge for order {$orderId} timed out after 30s waiting for the payment gateway");
    }

    private function reserveStock(int $orderId): never
    {
        throw new RuntimeException("Could not reserve stock for order {$orderId}: warehouse 7 returned status 503");
    }

    private function parseCoupon(int $orderId): never
    {
        throw new InvalidArgumentException("Coupon 'SPRING-{$orderId}' is not valid for order {$orderId}");
    }
}
