<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Domain\Contract;

/**
 * Removes the oldest rows of a segment, for the purge only. It is a port of its own, beside the append-only
 * `AuditRowRepository`, so that the right to delete can be held by another database account than the one that writes.
 */
interface SegmentPurger
{
    /**
     * Removes the rows of the segment up to and including a sequence, never one after it: a row appended while the
     * purge runs stays.
     *
     * @return int the rows removed
     */
    public function purge(string $segment, int $throughSequence): int;
}
