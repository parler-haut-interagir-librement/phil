<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Holidays;

use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidHoliday;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayCalendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Holiday::class)]
#[CoversClass(HolidayCalendar::class)]
#[CoversClass(InvalidHoliday::class)]
final class HolidayCalendarTest extends TestCase
{
    /**
     * @param list<Holiday> $holidays
     *
     * @return list<string>
     */
    private function keys(array $holidays): array
    {
        return array_map(static fn (Holiday $holiday): string => $holiday->key, $holidays);
    }

    public function testTheLastDayIsIncluded(): void
    {
        self::assertSame('2027-07-01', new Holiday('h', 'Holiday', '2027-07-01')->lastDay());
        self::assertSame('2028-02-29', new Holiday('h', 'Holiday', '2028-02-28', 2)->lastDay());
        self::assertSame('2028-06-30', new Holiday('h', 'Holiday', '2027-07-01', 366)->lastDay());
        self::assertSame(str_repeat('é', 200), new Holiday('h', str_repeat('é', 200), '2027-07-01')->name);
    }

    #[DataProvider('notHolidays')]
    public function testAHolidayOutOfBoundsIsRefused(string $key, string $name, int $days): void
    {
        $this->expectException(InvalidHoliday::class);

        new Holiday($key, $name, '2027-07-01', $days);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function notHolidays(): iterable
    {
        yield 'no key' => ['', 'Holiday', 1];
        yield 'a key of 256 bytes' => [str_repeat('k', 256), 'Holiday', 1];
        yield 'no name' => ['h', ' ', 1];
        yield 'a name of 201 characters' => ['h', str_repeat('a', 201), 1];
        yield 'a name on two lines' => ['h', "Holi\nday", 1];
        yield 'no day' => ['h', 'Holiday', 0];
        yield 'longer than a year' => ['h', 'Holiday', 367];
    }

    public function testAHolidayStartsOnADay(): void
    {
        $this->expectException(InvalidDay::class);

        new Holiday('h', 'Holiday', '2027-02-29');
    }

    public function testHolidaysAreGivenByDayThenByName(): void
    {
        $calendar = new HolidayCalendar([new Holiday('c', 'Z', '2027-07-01'), new Holiday('b', 'A', '2027-07-01'), new Holiday('a', 'Z', '2027-01-01')]);

        self::assertSame(['a', 'b', 'c'], $this->keys($calendar->holidays));
    }

    public function testHolidaysWorkedAreLeftOutByKeyOrByName(): void
    {
        $calendar = new HolidayCalendar([
            new Holiday('good-friday', 'Good Friday', '2027-03-26'),
            new Holiday('uid-2027', 'Remembrance Day', '2027-11-11'),
            new Holiday('uid-2028', 'Remembrance Day', '2028-11-11'),
            new Holiday('01', 'New Year', '2027-01-01'),
        ], worked: ['good-friday', 'Remembrance Day', '1', 'new year']);

        self::assertSame(['01'], $this->keys($calendar->holidays));
    }

    public function testAHolidayIsInAPeriodWhenOneOfItsDaysIs(): void
    {
        $calendar = new HolidayCalendar([new Holiday('h', 'Holiday', '2027-12-24', 3)]);

        self::assertSame([], $calendar->between('2027-12-01', '2027-12-23'));
        self::assertSame(['h'], $this->keys($calendar->between('2027-12-01', '2027-12-24')));
        self::assertSame(['h'], $this->keys($calendar->between('2027-12-26', '2027-12-31')));
        self::assertSame([], $calendar->between('2027-12-27', '2027-12-31'));
    }

    public function testTheHolidaysOfAPeriodAreAList(): void
    {
        $calendar = new HolidayCalendar([new Holiday('a', 'A', '2027-01-01'), new Holiday('b', 'B', '2027-07-01')]);

        self::assertSame([0], array_keys($calendar->between('2027-06-01', '2027-07-31')));
    }

    public function testACalendarHolds5000Holidays(): void
    {
        $holiday = new Holiday('h', 'Holiday', '2027-07-01');

        self::assertCount(5000, new HolidayCalendar(array_fill(0, 5000, $holiday))->holidays);

        $this->expectException(InvalidHoliday::class);
        $this->expectExceptionMessageIsOrContains('at most 5000 holidays');

        new HolidayCalendar(array_fill(0, 5001, $holiday));
    }
}
