<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Holidays;

use Override;
use Phil\Availability\Exception\HolidaySourceFailed;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidFeed;
use Phil\Availability\Holidays\DailyRefresh;
use Phil\Availability\Holidays\FeedRefresher;
use Phil\Availability\Holidays\FeedState;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayEvent;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\Availability\Tests\Support\ArrayFeedStates;
use Phil\Availability\Tests\Support\FixedClock;
use Phil\Availability\Tests\Support\ScriptedSource;
use Phil\Availability\Tests\Support\Time;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FeedRefresher::class)]
#[CoversClass(HolidaySourceFailed::class)]
final class FeedRefresherTest extends TestCase
{
    private ScriptedSource $source;

    private ArrayFeedStates $states;

    private FixedClock $clock;

    #[Override]
    protected function setUp(): void
    {
        $this->source = new ScriptedSource();
        $this->states = new ArrayFeedStates();
        $this->clock = new FixedClock('2027-03-10 12:00');
    }

    private function refresher(): FeedRefresher
    {
        return new FeedRefresher($this->source, $this->states, $this->clock);
    }

    private function feed(string $id = 'ca'): HolidayFeed
    {
        return new HolidayFeed($id, 'https://example.com/private-token/'.$id.'.ics');
    }

    private function event(string $day): HolidayEvent
    {
        return new HolidayEvent('uid-'.$day, 'Holiday', $day);
    }

    /**
     * @return list<string>
     */
    private function days(?FeedState $state): array
    {
        return array_map(static fn (Holiday $holiday): string => $holiday->firstDay, $state->holidays ?? []);
    }

    public function testAReadKeepsTheHolidaysFrom31DaysBeforeTo731After(): void
    {
        $this->source->answers['ca'] = array_map($this->event(...), ['2029-03-11', '2029-03-10', '2027-07-01', '2027-02-07', '2027-02-06']);
        $state = $this->refresher()->refresh($this->feed());

        self::assertSame(['2027-02-07', '2027-07-01', '2029-03-10'], $this->days($state));
        self::assertFalse($state->isFailing());
        self::assertEquals($this->clock->now(), $state->succeededAt);
        self::assertSame($state->toArray(), $this->states->load('ca')?->toArray());
    }

    /**
     * At 22:00 in Toronto, it is the next day in UTC: the holiday of today was lost two hours before its end.
     */
    public function testTodayIsReadOnTheClockOfTheSchedule(): void
    {
        $this->clock->time = '2027-07-02 02:00';
        $this->source->answers['ca'] = [$this->event('2027-07-01'), $this->event('2027-07-02'), $this->event('2027-07-03')];
        $refresher = new FeedRefresher($this->source, $this->states, $this->clock, new DailyRefresh(4, 30, Time::toronto()), past: 0, ahead: 1);

        self::assertSame(['2027-07-01', '2027-07-02'], $this->days($refresher->refresh($this->feed())));
    }

    public function testAFailureKeepsTheLastHolidays(): void
    {
        $this->source->answers['ca'] = [$this->event('2027-07-01')];
        $this->refresher()->refresh($this->feed());
        $this->clock->time = '2027-03-11 12:00';
        $this->source->answers['ca'] = HolidaySourceFailed::because('The server answered 503.');
        $state = $this->refresher()->refresh($this->feed());

        self::assertSame(['2027-07-01'], $this->days($state));
        self::assertSame('The server answered 503.', $state->failure);
        self::assertSame(1, $state->failures);
        self::assertEquals(Time::at('2027-03-10 07:00'), $state->succeededAt);
        self::assertSame($state->toArray(), $this->states->load('ca')?->toArray());
    }

    public function testAFeedEmptiedKeepsTheLastHolidays(): void
    {
        $this->source->answers['ca'] = [$this->event('2027-07-01')];
        $this->refresher()->refresh($this->feed());
        $this->source->answers['ca'] = [];
        $state = $this->refresher()->refresh($this->feed());

        self::assertSame(['2027-07-01'], $this->days($state));
        self::assertSame('The feed gives no holiday for the period read.', $state->failure);
    }

    public function testAFeedWithoutAHolidayInThePeriodFailsAtItsFirstRead(): void
    {
        $this->source->answers['ca'] = [$this->event('2020-07-01')];
        $state = $this->refresher()->refresh($this->feed());

        self::assertTrue($state->isFailing());
        self::assertNull($state->succeededAt);
        self::assertSame([], $state->holidays);
    }

    public function testAFeedWithTooManyEventsFails(): void
    {
        $this->source->answers['ca'] = array_fill(0, 5001, $this->event('2027-07-01'));

        self::assertSame('At most 5000 events are read at once.', $this->refresher()->refresh($this->feed())->failure);
    }

    /**
     * A day the source could not read stopped the feeds after it.
     */
    public function testAnInvalidDayInAFeedDoesNotStopTheNextOnes(): void
    {
        $this->source->answers = ['broken' => InvalidDay::because('Not a day.'), 'ca' => [$this->event('2027-07-01')]];
        $states = $this->refresher()->refreshDue([$this->feed('broken'), $this->feed('ca')]);

        self::assertSame(['broken', 'ca'], $this->source->read);
        self::assertSame('Not a day.', $states[0]->failure);
        self::assertSame(['2027-07-01'], $this->days($states[1]));
    }

    public function testOnlyTheFeedsDueAreRead(): void
    {
        $this->source->answers = ['read' => [$this->event('2027-07-01')], 'failed' => HolidaySourceFailed::because('Unreachable.')];
        $feeds = [$this->feed('read'), $this->feed('failed')];

        $read = [];

        foreach (['2027-03-10 12:00', '2027-03-10 12:59', '2027-03-10 13:00', '2027-03-11 04:00'] as $time) {
            $this->clock->time = $time;
            $read[$time] = array_map(static fn (FeedState $state): string => $state->feedId, $this->refresher()->refreshDue($feeds));
        }

        self::assertSame([
            '2027-03-10 12:00' => ['read', 'failed'],
            '2027-03-10 12:59' => [],
            '2027-03-10 13:00' => ['failed'],
            '2027-03-11 04:00' => ['read', 'failed'],
        ], $read);
        self::assertSame(['read', 'failed', 'failed', 'read', 'failed'], $this->source->read);
    }

    public function testARefreshReadsAFeedThatIsNotDue(): void
    {
        $this->source->answers['ca'] = [$this->event('2027-07-01')];
        $this->refresher()->refresh($this->feed());
        $this->refresher()->refresh($this->feed());

        self::assertSame(['ca', 'ca'], $this->source->read);
    }

    public function testWhatIsKeptNeverHoldsTheAddress(): void
    {
        $this->source->answers = ['ca' => [$this->event('2027-07-01')], 'failed' => HolidaySourceFailed::because('Unreachable.')];
        $this->refresher()->refreshDue([$this->feed('ca'), $this->feed('failed')]);

        self::assertStringNotContainsString('private-token', implode('', $this->states->kept));
    }

    #[DataProvider('periods')]
    public function testAPeriodOutOfBoundsIsRefused(int $past, int $ahead, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidFeed::class);
        }

        $this->source->answers['ca'] = [$this->event('2027-03-10')];
        $refresher = new FeedRefresher($this->source, $this->states, $this->clock, past: $past, ahead: $ahead);

        self::assertFalse($refresher->refresh($this->feed())->isFailing());
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function periods(): iterable
    {
        yield 'the shortest' => [0, 1, true];
        yield 'the longest' => [3660, 3660, true];
        yield 'a past below zero' => [-1, 1, false];
        yield 'a past too long' => [3661, 1, false];
        yield 'nothing ahead' => [0, 0, false];
        yield 'too far ahead' => [0, 3661, false];
    }
}
