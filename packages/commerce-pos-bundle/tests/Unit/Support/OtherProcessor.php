<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Support;

use Override;
use Phil\CommerceBundle\Domain\ValueObject\PaymentNotification;
use Phil\CommercePosBundle\Application\Contract\PaymentTerminal;
use Phil\CommercePosBundle\Application\TerminalCharge;
use Phil\CommercePosBundle\Infrastructure\Terminal\FakePaymentTerminal;
use Phil\Money\Money;

/**
 * A second processor of connected terminals, with its own secret, name and signature header.
 */
final readonly class OtherProcessor implements PaymentTerminal
{
    public const string SIGNATURE_HEADER = 'x-other-signature';

    public FakePaymentTerminal $processor;

    public function __construct(
        private string $name = 'other',
        private string $header = self::SIGNATURE_HEADER,
    ) {
        $this->processor = new FakePaymentTerminal('another secret of sixteen bytes or more');
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function present(TerminalCharge $charge): string
    {
        return $this->processor->present($charge);
    }

    #[Override]
    public function cancel(string $device, string $processorReference): void
    {
        $this->processor->cancel($device, $processorReference);
    }

    #[Override]
    public function refund(string $processorReference, Money $amount, string $idempotencyKey): void
    {
        $this->processor->refund($processorReference, $amount, $idempotencyKey);
    }

    #[Override]
    public function recognises(array $headers): bool
    {
        return isset($headers[$this->header]);
    }

    #[Override]
    public function read(string $payload, array $headers): PaymentNotification
    {
        return $this->processor->read($payload, [FakePaymentTerminal::SIGNATURE_HEADER => $headers[$this->header] ?? []]);
    }
}
