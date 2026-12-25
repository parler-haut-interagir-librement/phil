<?php

declare(strict_types=1);

namespace Phil\CalendarImport\State;

/**
 * Where the state of each source is kept between two reads: a database table, a cache, a file. The library keeps
 * nothing itself, so that it serves every request of a worker alike.
 */
interface SourceStateStore
{
    public function load(string $sourceId): ?SourceState;

    /**
     * Saves the state only when the version kept for its source is the one before it, `$state->version - 1`; a source
     * without a state kept, or kept before versions were, is at 0. The check and the write are one operation, such as an
     * update on the version, so that of two refreshes at the same moment the later one never replaces what the other read.
     *
     * @return bool false when the state kept is of another version, or gone; nothing is written
     */
    public function save(SourceState $state): bool;
}
