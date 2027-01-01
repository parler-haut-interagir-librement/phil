<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Application\Contract;

use DateTimeImmutable;

/**
 * Where the purge of the scheduled changes stopped: the end of the last window the cache accepted, kept from one run to
 * the next.
 */
interface PurgeCursor
{
    /**
     * @return DateTimeImmutable|null null when no run succeeded yet, or it was forgotten
     */
    public function last(): ?DateTimeImmutable;

    public function advance(DateTimeImmutable $until): void;
}
