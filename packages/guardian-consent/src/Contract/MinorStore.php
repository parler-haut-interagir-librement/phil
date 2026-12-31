<?php

declare(strict_types=1);

namespace Phil\GuardianConsent\Contract;

use DateTimeImmutable;
use Phil\GuardianConsent\CalendarDate;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsent\Minor;

/**
 * Where the members below the age of consent are kept, one record per member.
 */
interface MinorStore
{
    public function get(MemberId $member): ?Minor;

    /**
     * Keeps the record, replacing the one of the same member.
     */
    public function save(Minor $minor): void;

    /**
     * Forgets the member's record; nothing happens when there is none.
     */
    public function remove(MemberId $member): void;

    /**
     * The members who reach the age of consent on `$date` or before, were not yet told of the handover and have not
     * confirmed their choices: those never tried first, then the oldest attempt, then the earliest to reach the age,
     * at most `$limit`.
     *
     * @param positive-int $limit
     *
     * @return list<Minor>
     */
    public function dueForHandover(CalendarDate $date, int $limit): array;

    /**
     * Records an attempt to tell the member, and says whether it is the caller's to make: only while the record kept
     * has the day and the last attempt of `$minor`, no notice and no handover. A store shared by several processes
     * does it atomically — an `UPDATE` whose count of rows it reads. Never adds a record.
     */
    public function claimHandover(Minor $minor, DateTimeImmutable $at): bool;

    /**
     * Records that the notice of the attempt made at `$at` has left; nothing happens when the record is gone, or its
     * last attempt is another.
     */
    public function markHandoverNoticed(MemberId $member, DateTimeImmutable $at): void;
}
