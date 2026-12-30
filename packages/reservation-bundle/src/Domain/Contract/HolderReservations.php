<?php

declare(strict_types=1);

namespace Phil\ReservationBundle\Domain\Contract;

use Phil\ReservationBundle\Domain\Model\Reservation;

/**
 * Every reservation of one holder, for their access and erasure requests. A port of its own, so that an application's
 * `ReservationRepository` written before it still works.
 */
interface HolderReservations
{
    /**
     * @return list<Reservation> of every resource and every status, by start
     */
    public function ofHolder(string $holder): array;

    /**
     * Saves the reservations changed, all or none.
     *
     * @param list<Reservation> $reservations
     */
    public function saveAll(array $reservations): void;
}
