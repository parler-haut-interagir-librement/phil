<?php

declare(strict_types=1);

namespace Phil\BulkActions\Contract;

use DateTimeImmutable;
use Phil\BulkActions\Exception\RunChanged;
use Phil\BulkActions\Run\BulkRun;
use Phil\BulkActions\Run\RunId;

/**
 * Keeps the runs between their chunks. Kept in the database of the items, a save inside the chunk's transaction
 * commits the outcomes with the changes.
 */
interface RunStore
{
    /**
     * Writes the run only if it is still the one that was read, in one atomic step: the stored revision must be the one
     * before $run->revision, and a run of revision 1 must not be stored yet. Of two workers holding the same run, one
     * saves it and the other gets RunChanged.
     *
     * @throws RunChanged when the run was saved by someone else meanwhile
     */
    public function save(BulkRun $run): void;

    public function get(RunId $id): ?BulkRun;

    /**
     * The runs that are not over and whose last activity is at the moment given or before, the oldest first.
     *
     * @return list<RunId> at most $limit
     */
    public function idle(DateTimeImmutable $since, int $limit): array;
}
