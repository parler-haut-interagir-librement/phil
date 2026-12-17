<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional\App;

use Override;
use Phil\CommerceBundle\Application\Port\PaymentGateway;
use Phil\CommerceBundle\Domain\Exception\InvalidNotification;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommerceBundle\Domain\ValueObject\PaymentStart;
use Phil\Money\Money;
use RuntimeException;

/**
 * A processor, as an application would plug one in: `redirect` sends the buyer to the processor's page, `inline`
 * gives a client secret, `offline` gives neither, and `failing` is a processor out of reach.
 */
final class TestGateway implements PaymentGateway
{
    /** Kept across the kernels a client boots, one per request; the test case sets it back. */
    public static int $started = 0;

    #[Override]
    public function supports(string $method): bool
    {
        return \in_array($method, ['redirect', 'inline', 'offline', 'failing'], true);
    }

    #[Override]
    public function start(Payment $payment, Order $order): PaymentStart
    {
        ++self::$started;

        return match ($payment->method) {
            'redirect' => PaymentStart::of('pay_'.$payment->id, 'https://pay.example/'.$payment->id),
            'inline' => PaymentStart::of('pay_'.$payment->id, null, 'secret_'.$payment->id),
            'failing' => throw new RuntimeException('The processor is out of reach.'),
            default => PaymentStart::of('pay_'.$payment->id),
        };
    }

    #[Override]
    public function refund(Payment $payment, Money $amount, string $idempotencyKey): void
    {
    }

    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        throw InvalidNotification::because('The test processor sends no notification.');
    }
}
