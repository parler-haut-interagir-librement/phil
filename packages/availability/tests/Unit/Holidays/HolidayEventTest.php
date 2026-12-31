<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Holidays;

use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidHoliday;
use Phil\Availability\Holidays\HolidayEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HolidayEvent::class)]
final class HolidayEventTest extends TestCase
{
    #[DataProvider('names')]
    public function testANameTooLongForAHolidayIsMadeOne(string $summary, string $name): void
    {
        $holiday = new HolidayEvent('uid', $summary, '2027-07-01')->on('2028-07-01');

        self::assertSame($name, $holiday->name);
        self::assertSame('2028-07-01', $holiday->firstDay);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'as it is' => ['Canada Day', 'Canada Day'];
        yield 'on two lines' => ["Canada\nDay", 'Canada Day'];
        yield 'over 200 characters' => [str_repeat('é', 201), str_repeat('é', 200)];
    }

    public function testItsHolidaysLastAsLongAsIt(): void
    {
        $holiday = new HolidayEvent('uid', 'Break', '2027-12-24', 3)->on('2027-12-24');

        self::assertSame('uid', $holiday->key);
        self::assertSame(3, $holiday->days);
        self::assertSame(1, new HolidayEvent('uid', 'Day', '2027-12-24')->days);
    }

    #[DataProvider('uids')]
    public function testAUidThatIsNoKeyIsHashed(string $uid, string $key): void
    {
        $event = new HolidayEvent($uid, 'Holiday', '2027-07-01');

        self::assertSame($uid, $event->uid);
        self::assertSame($key, $event->key);
        self::assertSame($key, $event->on('2027-07-01')->key);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function uids(): iterable
    {
        yield '255 bytes' => [str_repeat('u', 255), str_repeat('u', 255)];
        yield '300 bytes' => [str_repeat('u', 300), hash('sha256', str_repeat('u', 300))];
        yield 'empty' => ['', hash('sha256', '')];
        yield 'not UTF-8' => ["\xFF", hash('sha256', "\xFF")];
    }

    public function testAnEventWithoutANameIsRefused(): void
    {
        $this->expectException(InvalidHoliday::class);
        $this->expectExceptionMessageIsOrContains('A holiday has a name.');

        new HolidayEvent('uid', " \n", '2027-07-01');
    }

    public function testACancelledOccurrenceNeedsNoName(): void
    {
        $event = new HolidayEvent('uid', '', '2027-07-01', occurrence: '2027-07-01', cancelled: true);

        self::assertSame('', $event->name);

        $this->expectException(InvalidHoliday::class);

        $event->on('2027-07-01');
    }

    #[DataProvider('lengths')]
    public function testAnEventLastsOneTo366Days(int $days, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidHoliday::class);
        }

        self::assertSame($days, new HolidayEvent('uid', 'Holiday', '2027-07-01', $days)->days);
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function lengths(): iterable
    {
        yield 'none' => [0, false];
        yield 'one' => [1, true];
        yield 'a leap year' => [366, true];
        yield 'more than a year' => [367, false];
    }

    public function testAtMost1000DatesAreAddedAndTakenAway(): void
    {
        $dates = array_map(static fn (int $day): string => CalendarDays::shift('2027-01-01', $day), range(0, 999));
        $event = new HolidayEvent('uid', 'Holiday', '2027-07-01', additions: $dates, exclusions: $dates);

        self::assertCount(1000, $event->additions);
        self::assertCount(1000, $event->exclusions);

        $refused = 0;

        foreach (['additions', 'exclusions'] as $which) {
            try {
                new HolidayEvent('uid', 'Holiday', '2027-07-01', ...[$which => [...$dates, '2030-01-01']]);
            } catch (InvalidHoliday) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused);
    }

    public function testEveryDayIsChecked(): void
    {
        $refused = 0;

        foreach ([
            static fn (): HolidayEvent => new HolidayEvent('uid', 'Holiday', '2027-02-29'),
            static fn (): HolidayEvent => new HolidayEvent('uid', 'Holiday', '2027-07-01', additions: ['2027-02-29']),
            static fn (): HolidayEvent => new HolidayEvent('uid', 'Holiday', '2027-07-01', exclusions: ['2027-02-29']),
            static fn (): HolidayEvent => new HolidayEvent('uid', 'Holiday', '2027-07-01', occurrence: '2027-02-29'),
        ] as $create) {
            try {
                $create();
            } catch (InvalidDay) {
                ++$refused;
            }
        }

        self::assertSame(4, $refused);
    }
}
