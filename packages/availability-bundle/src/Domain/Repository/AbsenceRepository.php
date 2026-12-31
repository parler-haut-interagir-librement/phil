<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\AvailabilityBundle\Domain\ValueObject\ListedAbsence;

/**
 * Where the absences are kept.
 */
interface AbsenceRepository
{
    /**
     * The absence as the database holds it now, whatever was read before.
     */
    public function get(AbsenceId $id): ?StoredAbsence;

    /**
     * The same, inside a transaction: another request that holds it is waited for, and none changes it until the end.
     */
    public function hold(AbsenceId $id): ?StoredAbsence;

    public function save(StoredAbsence $absence): void;

    public function remove(StoredAbsence $absence): void;

    /**
     * One page of the absences still to end, the first to start first, or of those over, the last first.
     *
     * @param ?list<string> $resources only those of these resources
     *
     * @return list<ListedAbsence>
     */
    public function page(?array $resources, DateTimeImmutable $now, bool $past, int $offset, int $limit): array;

    /**
     * @param ?list<string> $resources
     */
    public function count(?array $resources, DateTimeImmutable $now, bool $past): int;

    /**
     * @return list<StoredAbsence> those that overlap a period, by start
     */
    public function between(DateTimeImmutable $from, DateTimeImmutable $until, int $limit): array;

    /**
     * @param list<string> $resources
     *
     * @return list<StoredAbsence> every one, by start
     */
    public function of(array $resources): array;

    /**
     * Removes every absence of these resources, and forwards nobody to them any more.
     *
     * @param list<string> $resources
     */
    public function forget(array $resources): void;

    /**
     * Removes the absences that ended before a moment.
     *
     * @return int how many
     */
    public function purge(DateTimeImmutable $before): int;
}
