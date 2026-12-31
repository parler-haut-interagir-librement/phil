<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Event;

/**
 * Reservations already made that a new or changed absence overlaps: someone must move or cancel them. Each is told once,
 * unless the absence moves away and comes back.
 */
final readonly class ReservationsOverlapped
{
    /**
     * @param non-empty-list<string> $reservationIds by start
     */
    public function __construct(
        public string $absenceId,
        public string $resourceId,
        public array $reservationIds,
    ) {
    }
}
