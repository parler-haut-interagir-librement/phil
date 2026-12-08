<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Application;

use Phil\CommerceBundle\Application\Port\PaymentGateway;

/**
 * The payment methods the store accepts now: those a registered gateway answers for, and those paid offline. A cart
 * reviewed with a method outside them keeps the issue of a method withdrawn.
 */
final readonly class PaymentMethods
{
    /**
     * @param iterable<PaymentGateway> $gateways
     * @param list<string>             $offlineMethods as `phil_commerce.offline_payments` lists them
     */
    public function __construct(
        private iterable $gateways,
        private array $offlineMethods = [],
    ) {
    }

    public function accepts(string $method): bool
    {
        if (\in_array($method, $this->offlineMethods, true)) {
            return true;
        }

        foreach ($this->gateways as $gateway) {
            if ($gateway->supports($method)) {
                return true;
            }
        }

        return false;
    }
}
