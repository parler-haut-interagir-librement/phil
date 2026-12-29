<?php

declare(strict_types=1);

namespace Phil\CommerceBundle\Tests\Unit\Support;

use Override;
use Phil\CommerceBundle\Application\Port\DeclaresCapabilities;
use Phil\CommerceBundle\Application\Port\OffSessionGateway;
use Phil\CommerceBundle\Domain\Exception\ChargeRefused;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\GatewayCapabilities;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\CommerceBundle\Domain\ValueObject\SavedPaymentMethod;
use Phil\Money\Money;

/**
 * A processor that charges saved methods: a `FakeGateway` that records the charges asked, and declares the
 * capabilities a test gives it, or none, to be read by its ports.
 */
final class FakeOffSessionGateway implements OffSessionGateway, DeclaresCapabilities
{
    /** @var list<array{string, string, string}> the payment, the customer and the method of each charge asked */
    public array $charges = [];

    /** What the processor answers when asked for a charge whose answer was lost. */
    public ?PaymentStart $found = null;

    public ?ChargeRefused $refusal = null;

    public readonly FakeGateway $processor;

    public function __construct(
        string $method = 'card',
        private readonly ?GatewayCapabilities $declared = null,
    ) {
        $this->processor = new FakeGateway($method);
    }

    #[Override]
    public function chargeOffSession(Payment $payment, Order $order, SavedPaymentMethod $saved): PaymentStart
    {
        $this->charges[] = [$payment->id, $saved->customerReference, $saved->methodReference];

        return $this->refusal instanceof ChargeRefused ? throw $this->refusal : PaymentStart::of('off-'.\count($this->charges));
    }

    #[Override]
    public function findOffSessionCharge(Payment $payment, SavedPaymentMethod $saved): ?PaymentStart
    {
        return $this->found;
    }

    #[Override]
    public function capabilities(): GatewayCapabilities
    {
        return $this->declared ?? GatewayCapabilities::of();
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
