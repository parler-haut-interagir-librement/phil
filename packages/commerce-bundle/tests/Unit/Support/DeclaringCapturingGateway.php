<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Support;

use Override;
use Phil\CommerceBundle\Application\Port\CapturingGateway;
use Phil\CommerceBundle\Application\Port\DeclaresCapabilities;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\Money\Money;

/**
 * A processor that captures later as its configuration allows: a `FakeCapturingGateway` that declares what a test
 * gives it, for the method `card`.
 */
final readonly class DeclaringCapturingGateway implements CapturingGateway, DeclaresCapabilities
{
    private FakeCapturingGateway $processor;

    public function __construct(
        private GatewayCapabilities $declared,
    ) {
        $this->processor = new FakeCapturingGateway('card');
    }

    /**
     * @return list<array{string, int}> the payment and the amount of each capture asked
     */
    public function captures(): array
    {
        return $this->processor->captures;
    }

    #[Override]
    public function capabilities(): GatewayCapabilities
    {
        return $this->declared;
    }

    #[Override]
    public function capture(Payment $payment, Money $amount): void
    {
        $this->processor->capture($payment, $amount);
    }

    #[Override]
    public function supports(string $method): bool
    {
        return $this->processor->supports($method);
    }

    #[Override]
    public function start(Payment $payment, Order $order): PaymentStart
    {
        return $this->processor->start($payment, $order);
    }

    #[Override]
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
        $this->processor->refund($payment, $amount, $idempotencyKey);
    }

    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        return $this->processor->read($payload, $headers);
    }
}
