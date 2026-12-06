<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Domain\Delivery;

use DateTimeImmutable;

/**
 * A wrong tracking number replaced: the number the customer was given, the right one, when, by whom and why. The
 * shipment keeps every correction, oldest first, so that a link already sent can be explained.
 */
final readonly class TrackingCorrection
{
    /**
     * @param DateTimeImmutable $at    the moment of the correction, in UTC, to the second
     * @param string            $actor the stable identifier of who corrected it
     */
    public function __construct(
        public string $previous,
        public string $corrected,
        public DateTimeImmutable $at,
        public string $actor,
        public string $reason,
    ) {
    }
}
