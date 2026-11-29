<?php

declare(strict_types=1);

namespace Phil\Milestones\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Milestones\Counter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Counter::class)]
final class CounterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function days(): iterable
    {
        yield 'a day before' => ['2027-03-01 10:00', '2027-02-28 10:00', 0];
        yield 'a second before the start' => ['2027-03-01 10:00', '2027-03-01 09:59:59', 0];
        yield 'at the start' => ['2027-03-01 10:00', '2027-03-01 10:00', 1];
        yield 'the last second of the first day' => ['2027-03-01 10:00', '2027-03-01 23:59:59', 1];
        yield 'the first second of the second day' => ['2027-03-01 10:00', '2027-03-02 00:00', 2];
        yield 'before the start time on the second day' => ['2027-03-01 10:00', '2027-03-02 09:00', 2];
        yield 'a month later' => ['2027-03-01 10:00', '2027-03-31 12:00', 31];
        yield 'across the spring change of offset' => ['2027-03-13 00:00', '2027-03-15 00:00', 3];
        yield 'across the fall change of offset' => ['2027-11-06 00:00', '2027-11-08 23:30', 3];
    }

    #[DataProvider('days')]
    public function testDayOf(string $start, string $now, int $day): void
    {
        $zone = new DateTimeZone('America/Toronto');

        self::assertSame($day, Counter::dayOf(new DateTimeImmutable($start, $zone), new DateTimeImmutable($now, $zone)));
    }

    public function testDaysAreCountedInTheZoneOfTheStart(): void
    {
        $start = new DateTimeImmutable('2027-03-01 20:00', new DateTimeZone('America/Toronto'));

        // 2027-03-02 02:00 in UTC is still 2027-03-01 21:00 in Toronto: the first day.
        self::assertSame(1, Counter::dayOf($start, new DateTimeImmutable('2027-03-02 02:00', new DateTimeZone('UTC'))));
        // 2027-03-02 05:30 in UTC is 2027-03-02 00:30 in Toronto: the second day.
        self::assertSame(2, Counter::dayOf($start, new DateTimeImmutable('2027-03-02 05:30', new DateTimeZone('UTC'))));
    }
}
