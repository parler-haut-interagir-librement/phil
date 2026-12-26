<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\BookingBundle\Domain\Model\GuestAppointment;

/**
 * Where what goes with the reservations of the page is kept.
 */
interface GuestAppointmentRepository
{
    public function get(string $reservation): ?GuestAppointment;

    public function save(GuestAppointment $appointment): void;

    /**
     * The appointments of a person: those their identifier holds, and those booked without one under their address,
     * whatever its case. An address proves only its mailbox: it never reaches what an identifier holds.
     *
     * @param string $subject an identifier or an address
     *
     * @return list<GuestAppointment> by date booked
     */
    public function about(string $subject): array;

    /**
     * Deletes them, those already gone or never saved left aside, even once a failure closed the unit of work.
     */
    public function remove(GuestAppointment ...$appointments): void;

    /**
     * Deletes those that ended before a moment.
     *
     * @return int how many
     */
    public function purge(DateTimeImmutable $before): int;
}
