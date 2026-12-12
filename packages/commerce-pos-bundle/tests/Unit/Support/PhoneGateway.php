<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Support;

use LogicException;
use Override;
use Phil\CommerceBundle\Application\Port\PaymentGateway;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\Money\Money;

/**
 * An online gateway for payment by QR code: "online" hands a page out, "widget" only a secret for a script in the page.
 */
final readonly class PhoneGateway implements PaymentGateway
{
    #[Override]
    public function supports(string $method): bool
    {
        return \in_array($method, ['online', 'widget'], true);
    }

    #[Override]
    public function start(Payment $payment, Order $order): PaymentStart
    {
        return 'online' === $payment->method
            ? PaymentStart::of('pi_'.$payment->id, 'https://pay.example/'.$payment->id)
            : PaymentStart::of('pi_'.$payment->id, clientSecret: 'secret');
    }

    #[Override]
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
        throw new LogicException('Not refunded here.');
    }

    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        throw new LogicException('Not notified here.');
    }
}
