<?php

declare(strict_types=1);

namespace Phil\ReservationBundle\Domain\Event;

/**
 * The holder of these reservations is about to be erased from them. Whoever keeps personal data beside a reservation,
 * and finds it by the holder, erases it now: once the event is dispatched, nothing leads from the holder to the
 * reservations any more. It carries identifiers only: a listener reads the rest.
 */
final readonly class HolderErasing
{
    /**
     * @param non-empty-list<string> $reservationIds
     */
    public function __construct(
        public array $reservationIds,
    ) {
    }
}
