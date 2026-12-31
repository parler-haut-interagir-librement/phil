<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application;

use DateInterval;
use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidFeed;
use Phil\Availability\Holidays\FeedProblem;
use Phil\Availability\Holidays\FeedRefresher;
use Phil\Availability\Holidays\FeedState;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\AvailabilityBundle\Application\Contract\ComputedHolidays;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Domain\Event\HolidayFeedFailed;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

/**
 * The calendars of holidays of the configuration: reads the feeds again when they are due, and tells how each one is
 * doing. A failure of one leaves the others alone, and is logged without its address.
 */
final readonly class HolidayFeeds
{
    /** The shortest time between two reads asked for by hand, unless the last one failed. */
    public const string PATIENCE = 'PT5M';

    /** The most holidays an overview holds. */
    private const int NEXT = 10;

    /**
     * @param ?FeedRefresher                                       $refresher null when there is no feed
     * @param array<string, array{label: string, address: string}> $feeds     by identifier
     */
    public function __construct(
        private ?FeedRefresher $refresher,
        private FeedStates $states,
        private ClockInterface $clock,
        #[SensitiveParameter]
        private array $feeds = [],
        private ?ComputedHolidays $almanac = null,
        private ?EventDispatcherInterface $events = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Reads the feeds that are due.
     *
     * @return int how many failed
     */
    public function refreshDue(): int
    {
        $failed = 0;

        foreach (array_keys($this->feeds) as $id) {
            $feed = $this->feed($id);

            foreach ($feed instanceof HolidayFeed ? $this->refresher?->refreshDue([$feed]) ?? [] : [] as $state) {
                $this->tell($state);
                $failed += (int) $state->isFailing();
            }

            $failed += (int) !$feed instanceof HolidayFeed;
        }

        return $failed;
    }

    /**
     * Reads one feed now. False, and nothing read, when it was read well less than five minutes ago; null when there is
     * no such feed, or its address is not one.
     */
    public function refresh(string $id): ?bool
    {
        $feed = $this->feed($id);

        if (!$feed instanceof HolidayFeed || !$this->refresher instanceof FeedRefresher) {
            return null;
        }

        $state = $this->states->load($id);

        if ($state instanceof FeedState && !$state->isFailing() && $state->checkedAt?->add(new DateInterval(self::PATIENCE)) > $this->clock->now()) {
            return false;
        }

        $this->tell($this->refresher->refresh($feed));

        return true;
    }

    /**
     * @return array<string, string> the labels by identifier, that of the almanac left to the page
     */
    public function labels(): array
    {
        return array_map(static fn (array $feed): string => $feed['label'], $this->feeds)
            + ($this->almanac instanceof ComputedHolidays ? [HolidayCalendars::ALMANAC => HolidayCalendars::ALMANAC] : []);
    }

    /**
     * @return list<FeedOverview>
     */
    public function overview(): array
    {
        $today = $this->clock->now()->format('Y-m-d');
        $last = CalendarDays::shift($today, 366);
        $overview = [];

        foreach ($this->feeds as $id => $feed) {
            $damaged = $this->states->isDamaged($id);
            $state = $damaged ? null : $this->states->load($id);
            $overview[] = new FeedOverview(
                $id,
                $feed['label'],
                $state?->checkedAt,
                $state?->succeededAt,
                null === $state?->failure ? null : FeedProblem::of($state->failure)->value,
                $damaged,
                \array_slice(new HolidayCalendar($state->holidays ?? [])->between($today, $last), 0, self::NEXT),
            );
        }

        if ($this->almanac instanceof ComputedHolidays) {
            $overview[] = new FeedOverview(
                HolidayCalendars::ALMANAC,
                HolidayCalendars::ALMANAC,
                next: \array_slice(new HolidayCalendar($this->almanac->between($today, $last))->holidays, 0, self::NEXT),
                refreshes: false,
            );
        }

        return $overview;
    }

    private function feed(string $id): ?HolidayFeed
    {
        if (!isset($this->feeds[$id])) {
            return null;
        }

        try {
            return new HolidayFeed($id, $this->feeds[$id]['address']);
        } catch (InvalidFeed) {
            $this->logger?->error('The address of the feed of holidays "{feed}" is empty or too long: it is not read.', ['feed' => $id]);

            return null;
        }
    }

    private function tell(FeedState $state): void
    {
        if (!$state->isFailing()) {
            return;
        }

        $this->logger?->warning('The feed of holidays "{feed}" could not be read, {failures} times in a row: {problem}.', [
            'feed' => $state->feedId,
            'failures' => $state->failures,
            'problem' => FeedProblem::of($state->failure ?? '')->value,
        ]);
        $this->events?->dispatch(new HolidayFeedFailed($state->feedId, $state->failures));
    }
}
