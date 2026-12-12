<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Application;

use DateTimeImmutable;
use Phil\AuditBundle\Domain\Chain\Anchor;
use Phil\AuditBundle\Domain\Chain\AuditRow;
use Phil\AuditBundle\Domain\Chain\Purge;
use Phil\AuditBundle\Domain\Contract\AnchorReader;
use Phil\AuditBundle\Domain\Contract\AuditRowRepository;
use Phil\AuditBundle\Domain\Contract\SegmentPurger;
use Psr\Clock\ClockInterface;

/**
 * The purge of the trail, segment by segment: a segment whose head was recorded before a limit is removed whole, never
 * a part of it, once an anchor holds both its first row and its head — the rows removed were fixed outside the database
 * first. The purge is recorded in the service segment before a row is removed, so that a purge cut short is in the
 * trail too; the anchors stay, and verification reads them against that record. The service segment is never purged.
 */
final readonly class Purging
{
    public function __construct(
        private AuditRowRepository $rows,
        private SegmentPurger $purger,
        private AnchorReader $anchors,
        private AuditTrail $trail,
        private ClockInterface $clock,
        private string $serviceSegment,
    ) {
    }

    /**
     * @param DateTimeImmutable $before the segments whose head was recorded before this instant are purged
     * @param bool              $dryRun nothing recorded nor removed: what would be
     *
     * @return array<string, Purge|null> each segment old enough, by name: its purge, or `null` when no anchor holds its
     *                                   first row and its head, and it is kept
     */
    public function purge(DateTimeImmutable $before, bool $dryRun = false): array
    {
        $purged = [];

        foreach ($this->rows->segments() as $segment) {
            $head = $this->rows->head($segment);
            // Read after the head: a segment purged meanwhile by another process has no first row any more.
            $first = $this->rows->first($segment);

            if ($segment === $this->serviceSegment || !$head instanceof AuditRow || !$first instanceof AuditRow || $head->recordedAt >= $before) {
                continue;
            }

            $purged[$segment] = $this->anchored($first, $head) ? $this->purgeOne($first, $head, $dryRun) : null;
        }

        return $purged;
    }

    private function purgeOne(AuditRow $first, AuditRow $head, bool $dryRun): Purge
    {
        $purge = Purge::of($first, $head, $this->clock->now());

        if (!$dryRun) {
            $this->trail->recordPurge($this->serviceSegment, $purge);
            $this->purger->purge($head->segment, $head->sequence);
        }

        return $purge;
    }

    private function anchored(AuditRow $first, AuditRow $head): bool
    {
        return array_any($this->anchors->anchors($head->segment), static fn (Anchor $anchor): bool => hash_equals($first->hash, $anchor->firstHash) && hash_equals($head->hash, $anchor->headHash));
    }
}
