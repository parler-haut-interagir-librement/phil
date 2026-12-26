<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Event;

use DateTimeImmutable;
use Override;
use Phil\Ddd\Event\DomainEvent;

/**
 * A gift was recorded from an order paid in full: what sends the receipt with the goal recalled, the notice to the
 * person a gift is made in the name of, or a thank-you. It carries identifiers and the time of the gift only; a listener reads the gift
 * from `DonationRepository`.
 */
final readonly class DonationReceived implements DomainEvent
{
    /**
     * @param string|null $pledge      the monthly pledge the gift opens or charges
     * @param bool        $opensPledge whether the gift is the first of its pledge
     */
    public function __construct(
        public string $donation,
        public string $fund,
        public string $orderNumber,
        public ?string $pledge,
        public bool $opensPledge,
        public DateTimeImmutable $receivedAt,
    ) {
    }

    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->receivedAt;
    }
}
