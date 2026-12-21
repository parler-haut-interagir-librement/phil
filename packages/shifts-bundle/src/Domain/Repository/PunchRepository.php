<?php

declare(strict_types=1);

namespace Phil\ShiftsBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\Shifts\Hours\Punch;
use Phil\Shifts\Roster\Roster;

/**
 * The punches, one per volunteer, shift and instant clocked in, and the shifts whose completion was dispatched.
 */
interface PunchRepository
{
    /**
     * Adds the punch with the coordinator who recorded it; false when the volunteer clocked in on that shift at that
     * instant already.
     */
    public function add(Punch $punch, string $recordedBy): bool;

    /**
     * Deletes the punch; false when there was none.
     */
    public function remove(string $shiftId, string $volunteer, DateTimeImmutable $clockedIn): bool;

    /**
     * The volunteer's punches, in the order they clocked in, 2,000 at most.
     *
     * @return list<Punch>
     *
     * @phpstan-impure
     */
    public function ofVolunteer(string $volunteer): array;

    /**
     * The punches on the shift, in the order they were clocked in, 2,000 at most.
     *
     * @return list<Punch>
     *
     * @phpstan-impure
     */
    public function ofShift(string $shiftId): array;

    /**
     * The shifts whose window ended in the period, `after` excluded, `until` included, whose completion was not
     * dispatched yet, in the order they ended.
     *
     * @return list<Roster>
     *
     * @phpstan-impure
     */
    public function toComplete(DateTimeImmutable $after, DateTimeImmutable $until, int $limit): array;

    /**
     * Remembers that the completion of the shift was dispatched; false when it was already.
     */
    public function markCompleted(string $shiftId, DateTimeImmutable $at): bool;

    /**
     * Deletes the volunteer's punches.
     */
    public function eraseVolunteer(string $volunteer): void;
}
