<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit\Value;

use DateTimeZone;
use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\Value\DateRange;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class DateRangeTest extends TestCase
{
    #[DataProvider('ranges')]
    public function testWhatARangeHolds(DateRange $range, string $written, bool $before, bool $first, bool $last, bool $after): void
    {
        self::assertSame($written, $range->write());
        self::assertSame([$before, $first, $last, $after], array_map($range->contains(...), ['2026-01-31', '2026-02-01', '2026-02-28', '2026-03-01']));
        self::assertFalse($range->contains('2026-02-29'));
    }

    /**
     * @return iterable<array{DateRange, string, bool, bool, bool, bool}>
     */
    public static function ranges(): iterable
    {
        yield [DateRange::on('2026-02-01'), '2026-02-01', false, true, false, false];
        yield [DateRange::between('2026-02-01', '2026-02-28'), '2026-02-01..2026-02-28', false, true, true, false];
        yield [DateRange::since('2026-02-01'), '>=2026-02-01', false, true, true, true];
        yield [DateRange::until('2026-02-28'), '<=2026-02-28', true, true, true, false];
    }

    #[DataProvider('days')]
    public function testTheInstantsOfADay(string $day, string $zone, string $start, string $end): void
    {
        $range = DateRange::on($day);

        self::assertSame($start, $range->startsAt(new DateTimeZone($zone))?->format('c'));
        self::assertSame($end, $range->endsBefore(new DateTimeZone($zone))?->format('c'));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function days(): iterable
    {
        yield 'an ordinary day' => ['2026-12-31', 'America/Montreal', '2026-12-31T00:00:00-05:00', '2027-01-01T00:00:00-05:00'];
        yield 'a day of 25 hours' => ['2026-11-01', 'America/Montreal', '2026-11-01T00:00:00-04:00', '2026-11-02T00:00:00-05:00'];
        yield 'a day without a midnight' => ['2026-03-29', 'Asia/Beirut', '2026-03-29T01:00:00+03:00', '2026-03-30T00:00:00+03:00'];
        yield 'the day before one without a midnight' => ['2026-03-28', 'Asia/Beirut', '2026-03-28T00:00:00+02:00', '2026-03-29T01:00:00+03:00'];
    }

    public function testARangeWithoutAnEnd(): void
    {
        $utc = new DateTimeZone('UTC');

        self::assertNull(DateRange::since('2026-02-01')->endsBefore($utc));
        self::assertNull(DateRange::until('2026-02-01')->startsAt($utc));
    }

    #[DataProvider('wrongDays')]
    public function testADayThatDoesNotExistIsRefused(string $day): void
    {
        $this->expectException(InvalidClause::class);
        $this->expectExceptionMessageIsOrContains('A day is written as 2026-12-24; "'.$day.'" is not one.');

        DateRange::since($day);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function wrongDays(): iterable
    {
        yield ['2026-02-29'];
        yield ['2026-13-01'];
        yield ['0000-01-01'];
        yield ['2026-1-1'];
        yield ["2026-01-01\n"];
        yield ['12026-01-01'];
        yield ['today'];
    }

    public function testBothEndsAreDays(): void
    {
        $this->expectException(InvalidClause::class);
        $this->expectExceptionMessageIsOrContains('"x" is not one.');

        DateRange::until('x');
    }

    public function testARangeEndsAfterItStarts(): void
    {
        $this->expectException(InvalidClause::class);
        $this->expectExceptionMessageIsOrContains('A range of days ends after it starts.');

        DateRange::between('2026-02-02', '2026-02-01');
    }
}
