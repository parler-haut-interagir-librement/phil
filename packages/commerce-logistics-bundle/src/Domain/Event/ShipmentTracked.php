<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Event;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\DddBundle\Domain\Event\DomainEvent;

/**
 * A shipment received its tracking number after it left — the receipt of a parcel dropped off at the post office
 * counter: what sends the customer the tracking link, now that there is one. It carries identifiers only, the
 * shipment and the order; the number stays on the shipment.
 */
final readonly class ShipmentTracked implements DomainEvent
{
    private DateTimeImmutable $occurredAt;

    public function __construct(
        public string $shipmentId,
        public string $orderNumber,
        DateTimeImmutable $occurredAt,
    ) {
        $this->occurredAt = $occurredAt->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * The moment the tracking number was entered, in UTC.
     */
    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
