<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Support;

use Override;
use Phil\CommerceBundle\Application\Port\CapturingGateway;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\Money\Money;

/**
 * A processor that authorizes first and captures later: a `FakeGateway` that records the captures asked.
 */
final class FakeCapturingGateway implements CapturingGateway
{
    /** @var list<array{string, int}> the payment and the amount of each capture asked */
    public array $captures = [];

    public readonly FakeGateway $processor;

    public function __construct(string $method = 'card')
    {
        $this->processor = new FakeGateway($method);
    }

    #[Override]
    public function capture(Payment $payment, Money $amount): void
    {
        $this->captures[] = [$payment->id, $amount->minorUnits];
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
