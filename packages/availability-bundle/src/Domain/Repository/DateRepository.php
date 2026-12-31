<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Repository;

use Phil\Availability\DateException;
use Phil\AvailabilityBundle\Domain\Model\StoredDate;

/**
 * Where the days with hours of their own are kept.
 */
interface DateRepository
{
    /**
     * @return list<StoredDate> those from a day to another, both included, by day
     */
    public function between(string $resource, string $first, string $last): array;

    /**
     * The same days as the database holds them now, whatever was read before.
     *
     * @return list<DateException>
     */
    public function exceptions(string $resource, string $first, string $last): array;

    public function save(StoredDate ...$dates): void;

    /**
     * Whether there was such a day.
     */
    public function remove(string $resource, string $day): bool;

    /**
     * Removes the days before one.
     *
     * @return int how many
     */
    public function purge(string $before): int;
}
