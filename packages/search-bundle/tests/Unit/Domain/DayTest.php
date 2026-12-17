<?php

declare(strict_types=1);

namespace Phil\SearchBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\SearchBundle\Domain\ValueObject\Day;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Day::class)]
final class DayTest extends TestCase
{
    public function testTodayIsCountedInThePersonsTimeZone(): void
    {
        // Sunday 03:30 for the server is still Saturday evening in Montréal.
        $now = new DateTimeImmutable('2026-12-20 03:30:00', new DateTimeZone('UTC'));
        $montreal = Day::at($now, new DateTimeZone('America/Toronto'));

        self::assertSame('2026-12-19', $montreal->date());
        self::assertSame('2026-12-20', Day::at($now, new DateTimeZone('Europe/Paris'))->date());

        $quarters = $montreal->quarters();
        self::assertCount(96, $quarters);
        self::assertSame(['2026-12-19T05:00Z', '2026-12-19T05:15Z'], \array_slice($quarters, 0, 2));
        self::assertSame('2026-12-20T04:45Z', $quarters[95]);
    }

    public function testAPostPublishedSaturdayEveningInMontrealIsFoundOnSaturday(): void
    {
        $published = Day::quarterOf(new DateTimeImmutable('2026-12-19 22:10:00', new DateTimeZone('America/Toronto')));
        $now = new DateTimeImmutable('2026-12-20 03:30:00', new DateTimeZone('UTC'));

        self::assertSame('2026-12-20T03:00Z', $published, 'a quarter of an hour in UTC');
        self::assertContains($published, Day::at($now, new DateTimeZone('America/Toronto'))->quarters());
        self::assertNotContains($published, Day::at(new DateTimeImmutable('2026-12-19 12:00:00', new DateTimeZone('UTC')), new DateTimeZone('UTC'))->quarters(), 'a server counting in UTC puts it on Sunday');
    }

    /**
     * @return iterable<string, array{string, string, int, string, string}>
     */
    public static function days(): iterable
    {
        yield 'summer time begins' => ['2026-03-08 12:00', 'America/Toronto', 92, '2026-03-08T05:00Z', '2026-03-09T03:45Z'];
        yield 'summer time ends' => ['2026-11-01 12:00', 'America/Toronto', 100, '2026-11-01T04:00Z', '2026-11-02T04:45Z'];
        yield 'midnight skipped' => ['2026-09-06 12:00', 'America/Santiago', 92, '2026-09-06T04:00Z', '2026-09-07T02:45Z'];
        yield 'the day before a skipped midnight' => ['2026-09-05 12:00', 'America/Santiago', 96, '2026-09-05T04:00Z', '2026-09-06T03:45Z'];
        yield 'a quarter-hour offset' => ['2026-12-19 12:00', 'Asia/Kathmandu', 96, '2026-12-18T18:15Z', '2026-12-19T18:00Z'];
        yield 'the last instant of a day' => ['2026-12-19 23:59:59', 'UTC', 96, '2026-12-19T00:00Z', '2026-12-19T23:45Z'];
    }

    #[DataProvider('days')]
    public function testADayCoversItsQuartersWhateverItsLength(string $local, string $zone, int $count, string $first, string $last): void
    {
        $quarters = Day::at(new DateTimeImmutable($local, new DateTimeZone($zone)), new DateTimeZone($zone))->quarters();

        self::assertCount($count, $quarters);
        self::assertSame([$first, $last], [$quarters[0], $quarters[$count - 1]]);
    }

    public function testAnInstantFallsInItsQuarter(): void
    {
        $utc = new DateTimeZone('UTC');

        self::assertSame('2026-12-19T10:00Z', Day::quarterOf(new DateTimeImmutable('2026-12-19 10:00:00', $utc)));
        self::assertSame('2026-12-19T10:00Z', Day::quarterOf(new DateTimeImmutable('2026-12-19 10:14:59', $utc)));
        self::assertSame('2026-12-19T10:15Z', Day::quarterOf(new DateTimeImmutable('2026-12-19 10:15:00', $utc)));
        self::assertSame('2026-12-19T23:45Z', Day::quarterOf(new DateTimeImmutable('2026-12-19 23:59:59', $utc)));
        self::assertSame('1969-12-31T23:45Z', Day::quarterOf(new DateTimeImmutable('1969-12-31 23:59:00', $utc)), 'before 1970 too');
        self::assertSame('1969-12-31T23:45Z', Day::quarterOf(new DateTimeImmutable('1969-12-31 23:45:00', $utc)));
    }
}
