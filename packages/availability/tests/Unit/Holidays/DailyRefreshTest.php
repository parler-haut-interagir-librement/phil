<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Holidays;

use DateTimeZone;
use Phil\Availability\Exception\InvalidFeed;
use Phil\Availability\Holidays\DailyRefresh;
use Phil\Availability\Holidays\FeedState;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\Availability\Tests\Support\Time;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DailyRefresh::class)]
#[CoversClass(InvalidFeed::class)]
final class DailyRefreshTest extends TestCase
{
    private function state(): FeedState
    {
        return FeedState::of(new HolidayFeed('holidays-ca', 'https://example.com/holidays.ics'));
    }

    public function testAFeedNeverReadIsDue(): void
    {
        $refresh = new DailyRefresh(4, 30, Time::toronto());

        self::assertTrue($refresh->isDue(null, Time::at('2027-02-02 00:00')));
        self::assertTrue($refresh->isDue($this->state(), Time::at('2027-02-02 00:00')));
    }

    #[DataProvider('reads')]
    public function testAFeedIsReadOnceADayAfterItsTime(string $checkedAt, string $now, bool $due): void
    {
        $refresh = new DailyRefresh(4, 30, Time::toronto());
        $utc = new DateTimeZone('UTC');

        // The moments come in UTC, as a clock and a database give them.
        self::assertSame($due, $refresh->isDue($this->state()->succeeded([], Time::at($checkedAt)->setTimezone($utc)), Time::at($now)->setTimezone($utc)));
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function reads(): iterable
    {
        yield 'a minute before the time' => ['2027-02-01 10:00', '2027-02-02 04:29', false];
        yield 'at the time' => ['2027-02-01 10:00', '2027-02-02 04:30', true];
        yield 'read at the time' => ['2027-02-02 04:30', '2027-02-02 04:31', false];
        yield 'read a minute before the time' => ['2027-02-02 04:29', '2027-02-02 04:31', true];
        yield 'later the same day' => ['2027-02-02 04:31', '2027-02-02 23:59', false];
        yield 'after a day missed' => ['2027-01-30 10:00', '2027-02-02 01:00', true];
    }

    /**
     * 2:30 does not exist on March 14, 2027: the feed is read at 3:30.
     */
    public function testATimeTheClockSkipsIsTheTimeAfterIt(): void
    {
        $refresh = new DailyRefresh(2, 30, Time::toronto());
        $state = $this->state()->succeeded([], Time::at('2027-03-13 02:31'));

        self::assertFalse($refresh->isDue($state, Time::at('2027-03-14 03:15')));
        self::assertTrue($refresh->isDue($state, Time::at('2027-03-14 03:30')));
    }

    public function testAFeedThatFailedIsReadAgainAfterTheDelay(): void
    {
        $refresh = new DailyRefresh(4, 30, Time::toronto(), 60);
        $failed = $this->state()->failed('Unreachable.', Time::at('2027-02-02 04:31'));

        self::assertFalse($refresh->isDue($failed, Time::at('2027-02-02 05:30')));
        self::assertTrue($refresh->isDue($failed, Time::at('2027-02-02 05:31')));
        self::assertFalse($refresh->isDue($failed->succeeded([], Time::at('2027-02-02 05:31')), Time::at('2027-02-02 23:00')));
    }

    public function testTheDelayIsCountedInElapsedTimeWhenTheClockChanges(): void
    {
        $refresh = new DailyRefresh(0, 0, Time::toronto(), 60);
        $failed = $this->state()->failed('Unreachable.', Time::at('2027-03-14 01:30'));

        self::assertFalse($refresh->isDue($failed, Time::at('2027-03-14 03:29')));
        self::assertTrue($refresh->isDue($failed, Time::at('2027-03-14 03:30')));
    }

    public function testTheDefaultIsFourInUtcAndAnHour(): void
    {
        $refresh = new DailyRefresh();

        self::assertSame([4, 0, 'UTC', 60], [$refresh->hour, $refresh->minute, $refresh->timezone->getName(), $refresh->retryMinutes]);
    }

    #[DataProvider('schedules')]
    public function testAScheduleOutOfBoundsIsRefused(int $hour, int $minute, int $retry, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidFeed::class);
        }

        self::assertSame($retry, new DailyRefresh($hour, $minute, retryMinutes: $retry)->retryMinutes);
    }

    /**
     * @return iterable<string, array{int, int, int, bool}>
     */
    public static function schedules(): iterable
    {
        yield 'the earliest' => [0, 0, 5, true];
        yield 'the latest' => [23, 59, 1440, true];
        yield 'before the first hour' => [-1, 0, 60, false];
        yield 'after the last hour' => [24, 0, 60, false];
        yield 'before the first minute' => [4, -1, 60, false];
        yield 'after the last minute' => [4, 60, 60, false];
        yield 'a delay too short' => [4, 0, 4, false];
        yield 'a delay too long' => [4, 0, 1441, false];
    }
}
