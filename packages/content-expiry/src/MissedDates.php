<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use DateTimeImmutable;
use Phil\ContentExpiry\Contract\ContentInspector;
use Phil\ContentExpiry\Contract\ExpirySchedule;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Event\ExpiryBlocked;
use Phil\ContentExpiry\Event\PublicationMissed;
use Phil\ContentExpiry\Exception\ActionRefused;
use Phil\ContentExpiry\Exception\ContentChanged;
use Phil\ContentExpiry\Internal\Announcer;
use Phil\ContentExpiry\Internal\Instant;
use Phil\ContentExpiry\Record\ExpiryRecord;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Plans again, once a day, what the schedule gave up on: an expiry whose action kept being refused, and the publication at
 * the end of an embargo, brought forward by hand and refused then. When its date has passed, it is planned at once and the
 * team is warned. The schedule applies them, so that one failure stops no other.
 */
final readonly class MissedDates
{
    private const int BATCH = 100;

    private Announcer $announcer;

    public function __construct(
        private ExpiryStore $store,
        private ContentInspector $inspector,
        private ExpirySchedule $schedule,
        private ClockInterface $clock,
        EventDispatcherInterface $events,
        ?LoggerInterface $logger = null,
    ) {
        $this->announcer = new Announcer($events, $logger);
    }

    public function run(): MissedDatesReport
    {
        $now = Instant::of($this->clock->now());
        $expiries = 0;
        $embargoes = 0;
        $publications = 0;
        $unannounced = 0;
        $after = null;

        do {
            $records = $this->store->openAfter($after, self::BATCH);

            foreach ($records as $record) {
                $after = $record->publication;

                if ($this->planExpiry($record, $now)) {
                    ++$expiries;
                    $unannounced += $this->announcer->announce(new ExpiryBlocked($after, $record->reviewer, (string) $record->action, $record->target, $record->expiresAt ?? $now, $record->blockedReason)) ? 0 : 1;
                }

                if (!$record->visibleFrom instanceof DateTimeImmutable || !$this->planPublication($record, $record->visibleFrom, $now)) {
                    continue;
                }

                if ($record->isPublicationDue($now)) {
                    ++$publications;
                    $unannounced += $this->announcer->announce(new PublicationMissed($after, $record->reviewer, $record->visibleFrom)) ? 0 : 1;
                } else {
                    ++$embargoes;
                }
            }
        } while (self::BATCH === \count($records));

        return new MissedDatesReport($expiries, $embargoes, $publications, $unannounced);
    }

    private function planExpiry(ExpiryRecord $record, DateTimeImmutable $now): bool
    {
        return $record->isExpiryDue($now) && $this->plan($record, ExpirySchedule::EXPIRE, $now);
    }

    private function planPublication(ExpiryRecord $record, DateTimeImmutable $visibleFrom, DateTimeImmutable $now): bool
    {
        // Its expiry came first: the guard would refuse the publication every day.
        if ($record->expiresAt instanceof DateTimeImmutable && $record->expiresAt <= $now) {
            return false;
        }

        $facts = $this->inspector->inspect($record->publication);

        if (true === $facts?->isOnline() && $record->isPublicationDue($now)) {
            $this->endEmbargo($record);
        }

        return true === $facts?->hasDraft && !$facts->isOnline() && $this->plan($record, ExpirySchedule::PUBLISH, max($visibleFrom, $now));
    }

    /**
     * Without this, a content taken offline by hand later on would be published again.
     */
    private function endEmbargo(ExpiryRecord $record): void
    {
        try {
            $this->store->save($record->embargoedUntil(null));
        } catch (ContentChanged) {
            // Someone moved its dates in the meantime, or the next run will do it.
        }
    }

    private function plan(ExpiryRecord $record, string $transition, DateTimeImmutable $at): bool
    {
        if ($this->schedule->isPlanned($record->publication, $transition)) {
            return false;
        }

        try {
            $this->schedule->plan($record->publication, $transition, $at);

            return true;
        } catch (ActionRefused) {
            // Planned in a batch in the meantime: it is not missed any more.
            return false;
        }
    }
}
