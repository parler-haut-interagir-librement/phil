<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\BookingBundle\Domain\Model\BookingLink;

/**
 * Where the private links are kept, and their uses counted.
 */
interface BookingLinkRepository
{
    public function get(string $id): ?BookingLink;

    public function save(BookingLink $link): void;

    /**
     * @return list<BookingLink> those of a type, the newest first
     */
    public function ofType(string $type, int $limit = 100): array;

    /**
     * Takes one use of a link, if it still has one, in a single conditional update.
     *
     * @return bool whether the use was taken
     */
    public function take(string $id, DateTimeImmutable $now): bool;

    /**
     * Gives one use back.
     */
    public function giveBack(string $id): void;

    /**
     * Deletes those that expired before a moment.
     *
     * @return int how many
     */
    public function purge(DateTimeImmutable $before): int;
}
