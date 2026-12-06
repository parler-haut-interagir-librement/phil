<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Event;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\DddBundle\Domain\Event\DomainEvent;

/**
 * A shipment's wrong tracking number was replaced: what sends the customer the right link. It carries identifiers
 * only, the shipment and the order; the numbers and the reason stay in the shipment's corrections.
 */
final readonly class ShipmentTrackingCorrected implements DomainEvent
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
     * The moment of the correction, in UTC.
     */
    #[Override]
    public function occurredAt(): DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
