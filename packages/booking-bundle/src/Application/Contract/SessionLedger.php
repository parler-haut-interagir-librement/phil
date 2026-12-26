<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Application\Contract;

use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Domain\Model\SessionPackage;

/**
 * The balance of the packages of sessions. The adapter of the bundle keeps it in `phil/commerce-stored-value-bundle`.
 */
interface SessionLedger
{
    /**
     * Stores a package just sold, with all its sessions, both or neither.
     */
    public function open(SessionPackage $package): void;

    /**
     * Spends one session on an appointment. **Must be idempotent** for one package and one reservation.
     *
     * @throws GuestRefused when no session is left
     */
    public function spend(SessionPackage $package, string $reservationId): void;

    /**
     * Gives back the session an appointment spent. **Must be idempotent**, and change nothing when none was spent.
     */
    public function giveBack(SessionPackage $package, string $reservationId): void;

    /**
     * The sessions left.
     */
    public function left(SessionPackage $package): int;
}
