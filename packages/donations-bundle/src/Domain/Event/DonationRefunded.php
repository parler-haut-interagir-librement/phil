<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;
use Phil\Money\Money;

/**
 * A part of a gift, or all of it, went back to the donor. When the gift has an official tax receipt, that receipt now
 * states too much: the organization cancels or replaces it.
 */
final readonly class DonationRefunded implements DomainEvent
{
    /**
     * @param Money       $amount     what this refund took off the gift
     * @param string|null $taxReceipt the serial number of the tax receipt issued for the gift
     */
    public function __construct(
        public string $donation,
        public string $fund,
        public string $orderNumber,
        public Money $amount,
        public ?string $taxReceipt,
        private DateTimeImmutable $refundedAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->refundedAt;
    }
}
