<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use Phil\Availability\CalendarDays;
use Phil\Availability\Contract\HolidaySource;
use Phil\Availability\Exception\HolidaySourceFailed;
use Phil\Availability\Holidays\FeedRefresher;
use Phil\Availability\Holidays\FeedState;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayEvent;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\AvailabilityBundle\Application\Contract\ComputedHolidays;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Application\FeedOverview;
use Phil\AvailabilityBundle\Application\HolidayCalendars;
use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Domain\Event\HolidayFeedFailed;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\ErrorHandler\BufferingLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(HolidayFeeds::class)]
#[CoversClass(HolidayCalendars::class)]
#[CoversClass(FeedOverview::class)]
#[CoversClass(HolidayFeedFailed::class)]
final class HolidayFeedsTest extends TestCase
{
    /** The third has an address no feed takes. */
    private const array FEEDS = [
        'quebec' => ['label' => 'Québec', 'address' => 'https://calendar.example/secret-quebec.ics'],
        'france' => ['label' => 'France', 'address' => 'https://calendar.example/secret-france.ics'],
        'broken' => ['label' => 'Broken', 'address' => ''],
    ];

    private MockClock $clock;

    private FeedStates $states;

    private BufferingLogger $logger;

    /** @var list<object> */
    private array $events = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2027-03-01 12:00', 'UTC');
        $this->logger = new BufferingLogger();
        $this->states = new class implements FeedStates {
            /** @var array<string, FeedState> */
            private array $kept = [];

            public function load(string $feedId): ?FeedState
            {
                return 'damaged' === $feedId ? null : $this->kept[$feedId] ?? null;
            }

            public function save(FeedState $state): void
            {
                $this->kept[$state->feedId] = $state;
            }

            public function isDamaged(string $feedId): bool
            {
                return 'damaged' === $feedId;
            }
        };
    }

    /**
     * What is left in the logger would be written to the error output.
     */
    protected function tearDown(): void
    {
        $this->logger->cleanLogs();
    }

    public function testEveryFeedThatFailsIsToldWithoutItsAddress(): void
    {
        $feeds = $this->feeds(['quebec' => null, 'france' => null]);

        self::assertSame(3, $feeds->refreshDue());
        self::assertEquals([new HolidayFeedFailed('quebec', 1), new HolidayFeedFailed('france', 1)], $this->events);
        $logs = $this->logger->cleanLogs();
        self::assertSame(['warning', 'warning', 'error'], array_column($logs, 0));
        $context = array_column($logs, 2);
        self::assertSame(['feed' => 'quebec', 'failures' => 1, 'problem' => 'status'], $context[0]);
        self::assertSame(['feed' => 'broken'], $context[2]);
        self::assertStringNotContainsString('secret', serialize($logs));

        // Not due again before the delay: only the address nobody can read counts.
        self::assertSame(1, $feeds->refreshDue());
    }

    public function testNothingIsWrittenOfAFeedThatIsRead(): void
    {
        $feeds = $this->feeds(['quebec' => ['2027-06-24'], 'france' => ['2027-07-14']], ['quebec', 'france']);

        self::assertSame(0, $feeds->refreshDue());
        self::assertSame([], $this->events);
        self::assertSame([], $this->logger->cleanLogs());
    }

    public function testAFeedIsReadByHandFiveMinutesLater(): void
    {
        $feeds = $this->feeds(['quebec' => ['2027-06-24']]);

        self::assertTrue($feeds->refresh('quebec'));
        $this->clock->sleep(299);
        self::assertFalse($feeds->refresh('quebec'));
        $this->clock->sleep(1);
        self::assertTrue($feeds->refresh('quebec'));
        self::assertNull($feeds->refresh('broken'));

        // Kept without ever having been read.
        $this->states->save(FeedState::of(new HolidayFeed('france', 'https://calendar.example/france.ics')));
        self::assertTrue($feeds->refresh('france'));
        self::assertNull($feeds->refresh('unknown'));
        self::assertNull(new HolidayFeeds(null, $this->states, $this->clock, self::FEEDS)->refresh('quebec'));
        self::assertSame(0, new HolidayFeeds(null, $this->states, $this->clock)->refreshDue());
        self::assertSame(0, new HolidayFeeds(null, $this->states, $this->clock, ['quebec' => self::FEEDS['quebec']])->refreshDue());
    }

    public function testWithoutALoggerNorEvents(): void
    {
        $source = self::createStub(HolidaySource::class);
        $source->method('read')->willThrowException(HolidaySourceFailed::because('unreachable'));

        self::assertSame(3, new HolidayFeeds(new FeedRefresher($source, $this->states, $this->clock), $this->states, $this->clock, self::FEEDS)->refreshDue());
    }

    public function testTheOverview(): void
    {
        $days = array_map(static fn (int $day): string => CalendarDays::shift('2027-02-27', $day), range(0, 14));
        $feeds = $this->feeds(['quebec' => [...$days, '2028-03-01', '2028-03-02'], 'france' => ['2027-02-27', '2028-03-01', '2028-03-02']], ['quebec', 'france', 'damaged'], $this->almanac());
        $feeds->refreshDue();

        $overview = $feeds->overview();

        self::assertSame(['quebec' => 'Québec', 'france' => 'France', 'damaged' => 'Damaged', 'almanac' => 'almanac'], $feeds->labels());
        self::assertSame(['quebec', 'france', 'damaged', 'almanac'], array_column($overview, 'id'));
        // The next ten, from today, over a year.
        self::assertSame(array_map(static fn (int $day): string => CalendarDays::shift('2027-03-01', $day), range(0, 9)), array_column($overview[0]->next, 'firstDay'));
        self::assertSame(['2028-03-01'], array_column($overview[1]->next, 'firstDay'));
        self::assertSame([false, true, true, false], [$overview[0]->isEmpty(), $overview[2]->isEmpty(), $overview[2]->damaged, $overview[3]->isEmpty()]);
        self::assertSame([true, false], [$overview[0]->refreshes, $overview[3]->refreshes]);
        self::assertFalse($overview[3]->damaged);
        self::assertSame('2027-03-01 2028-03-01', $overview[3]->next[0]->name);
        self::assertCount(10, $overview[3]->next);
        self::assertSame(['quebec' => 'Québec'], new HolidayFeeds(null, $this->states, $this->clock, ['quebec' => self::FEEDS['quebec']])->labels());
        self::assertCount(1, new HolidayFeeds(null, $this->states, $this->clock, ['quebec' => self::FEEDS['quebec']])->overview());
    }

    public function testTheCalendarOfAResourceHoldsWhatItFollows(): void
    {
        $this->feeds(['quebec' => ['2027-06-24'], 'france' => ['2027-07-14']], ['quebec', 'france'])->refreshDue();
        $profile = new ResourceProfile(BookableResource::create('Ana', 1, 'America/Toronto'));
        $profiles = self::createStub(ProfileRepository::class);
        $profiles->method('get')->willReturnMap([['ana', $profile], ['bob', null]]);
        $holidays = static fn (HolidayCalendars $calendars, string $resource = 'ana'): array => array_column($calendars->of($resource, '2027-06-01', '2027-07-31')->holidays, 'name');
        $both = new HolidayCalendars($profiles, $this->states, ['quebec', 'france'], $this->almanac());

        $profile->follow(['quebec', 'france']);
        self::assertSame(['quebec 2027-06-24', 'france 2027-07-14'], $holidays($both));
        // A feed taken out of the configuration closes nothing more, though its state is still kept.
        self::assertSame(['france 2027-07-14'], $holidays(new HolidayCalendars($profiles, $this->states, ['france'])));
        self::assertSame([], $holidays($both, 'bob'));

        $profile->follow(['quebec', 'france', 'almanac']);
        self::assertCount(14, $holidays($both));
        self::assertSame([], array_diff(['quebec 2027-06-24', 'france 2027-07-14', '2027-06-01 2027-07-31'], $holidays($both)));

        $profile->follow(['quebec', 'almanac'], ['quebec 2027-06-24', '1']);
        self::assertSame(['2027-06-01 2027-07-31'], \array_slice($holidays($both), 0, 1));
        self::assertCount(12, $holidays($both));
        self::assertSame([], $holidays(new HolidayCalendars($profiles, $this->states, ['quebec'])));
    }

    /**
     * @param array<string, ?list<string>> $answers the days each feed holds, or null when it fails
     * @param list<string>                 $among   the feeds configured
     */
    private function feeds(array $answers, array $among = ['quebec', 'france', 'broken'], ?ComputedHolidays $almanac = null): HolidayFeeds
    {
        $source = self::createStub(HolidaySource::class);
        $source->method('read')->willReturnCallback(static fn (HolidayFeed $feed): array => array_map(
            static fn (string $day): HolidayEvent => new HolidayEvent($day, $feed->id.' '.$day, $day),
            $answers[$feed->id] ?? throw HolidaySourceFailed::because('status'),
        ));
        $events = new EventDispatcher();
        $events->addListener(HolidayFeedFailed::class, function (HolidayFeedFailed $event): void {
            $this->events[] = $event;
        });
        $feeds = array_intersect_key(self::FEEDS + ['damaged' => ['label' => 'Damaged', 'address' => 'https://calendar.example/damaged.ics']], array_flip($among));

        return new HolidayFeeds(new FeedRefresher($source, $this->states, $this->clock), $this->states, $this->clock, $feeds, $almanac, $events, $this->logger);
    }

    /**
     * Twelve holidays, the first named after the period asked for.
     */
    private function almanac(): ComputedHolidays
    {
        return new class implements ComputedHolidays {
            public function between(string $first, string $last): array
            {
                return array_map(static fn (int $day): Holiday => new Holiday('day-'.$day, 0 === $day ? $first.' '.$last : 'Day '.$day, CalendarDays::shift($first, $day)), range(0, 11));
            }
        };
    }
}
