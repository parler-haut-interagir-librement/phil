<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Infrastructure\Follow;

use Phil\FollowBundle\Application\Activities;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use Phil\SeriesBundle\Domain\Event\EntryAdded;

/**
 * Tells the followers of a series, through phil/follow-bundle, that an entry was added: the activity is published on
 * the series, and follow-bundle notifies each follower by phil/notifications-bundle at the level they chose. The
 * activity takes the entry's identifier, so an event dispatched twice reaches each follower once.
 */
final readonly class NotifySeriesFollowers
{
    /** The subject type of a series, as members follow it. */
    public const string SUBJECT = 'phil_series.series';

    public const string EVENT = 'entry.added';

    public function __construct(
        private Activities $activities,
        private string $subjectType = self::SUBJECT,
    ) {
    }

    public function __invoke(EntryAdded $event): void
    {
        $this->activities->publish(new SubjectReference($this->subjectType, $event->seriesId), self::EVENT, null, [], 'series-entry:'.$event->entryId);
    }
}
