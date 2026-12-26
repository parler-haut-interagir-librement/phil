<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Fixture;

use Override;
use Phil\BookingBundle\Application\Contract\AppointmentDeposits;
use Phil\BookingBundle\Domain\ValueObject\Deposit;
use RuntimeException;

/**
 * A payment provider that remembers what it was asked, and whose refunds fail while it is down.
 */
final class RecordingDeposits implements AppointmentDeposits
{
    public bool $down = false;

    /** @var list<array{Deposit, string}> */
    public array $asked = [];

    /** @var list<string> the refund keys */
    public array $refunded = [];

    #[Override]
    public function pay(Deposit $deposit, string $returnUrl): string
    {
        $this->asked[] = [$deposit, $returnUrl];

        return 'https://pay.example/'.$deposit->paymentKey();
    }

    #[Override]
    public function refund(Deposit $deposit): void
    {
        if ($this->down) {
            throw new RuntimeException('The provider is down.');
        }

        $this->refunded[] = $deposit->refundKey();
    }
}
