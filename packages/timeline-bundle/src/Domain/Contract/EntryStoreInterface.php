<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\Contract;

use Phil\TimelineBundle\Domain\ValueObject\Entry;

/**
 * The entries written by hand into a timeline, kept by the bundle.
 */
interface EntryStoreInterface
{
    /**
     * Keeps an entry of a timeline, in place of the one of the same identifier.
     */
    public function save(string $timeline, Entry $entry): void;

    /**
     * Forgets an entry of a timeline; whether it was there.
     */
    public function remove(string $timeline, string $id): bool;

    public function find(string $timeline, string $id): ?Entry;

    /**
     * The entries of a timeline, earliest first by the minute their date sorts at, then by identifier.
     *
     * @param positive-int $limit
     *
     * @return list<Entry>
     */
    public function entries(string $timeline, int $limit): array;

    /**
     * Forgets every entry of a timeline; how many there were.
     */
    public function clear(string $timeline): int;
}
