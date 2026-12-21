<?php

declare(strict_types=1);

namespace Phil\Shifts\Tests\Unit\Hours;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Hours\LocalTime;
use Phil\Shifts\Hours\Occurrence;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocalTime::class)]
final class LocalTimeTest extends TestCase
{
    public function testTheHourRepeatedWhenTheClocksFallBackInToronto(): void
    {
        $toronto = new DateTimeZone('America/Toronto');

        $earlier = LocalTime::resolve('2026-11-01', '01:45', $toronto);
        $later = LocalTime::resolve('2026-11-01', '01:45', $toronto, Occurrence::Later);

        self::assertSame('2026-11-01T05:45:00+00:00', $earlier->format('c'));
        self::assertSame('UTC', $earlier->getTimezone()->getName());
        self::assertSame('2026-11-01T06:45:00+00:00', $later->format('c'));
        self::assertSame('2026-11-01T05:45:00+00:00', LocalTime::resolve('2026-11-01', '01:45', $toronto, Occurrence::Earlier)->format('c'));
        self::assertTrue(LocalTime::isRepeated('2026-11-01', '01:00', $toronto));
        self::assertTrue(LocalTime::isRepeated('2026-11-01', '01:59', $toronto));
        self::assertFalse(LocalTime::isRepeated('2026-11-01', '00:59', $toronto));
        self::assertFalse(LocalTime::isRepeated('2026-11-01', '02:00', $toronto));
        self::assertFalse(LocalTime::isRepeated('2026-10-31', '01:45', $toronto));

        self::assertSame(Occurrence::Earlier, LocalTime::occurrenceOf($earlier, $toronto));
        self::assertSame(Occurrence::Later, LocalTime::occurrenceOf($later, $toronto));
        self::assertNull(LocalTime::occurrenceOf(new DateTimeImmutable('2026-11-01T07:45:00Z'), $toronto));
        self::assertSame('2026-11-01 01:45 -04:00', LocalTime::format($earlier, $toronto));
        self::assertSame('2026-11-01 01:45 -05:00', LocalTime::format($later, $toronto));
    }

    public function testATimeThatNamesOneInstant(): void
    {
        $toronto = new DateTimeZone('America/Toronto');

        self::assertSame('2026-07-01T16:00:00+00:00', LocalTime::resolve('2026-07-01', '12:00', $toronto, Occurrence::Later)->format('c'));
        self::assertSame('2026-12-01T05:00:00+00:00', LocalTime::resolve('2026-12-01', '00:00', $toronto)->format('c'));
        self::assertSame('2026-12-02T04:59:00+00:00', LocalTime::resolve('2026-12-01', '23:59', $toronto)->format('c'));
        self::assertSame('2026-11-01T01:45:00+00:00', LocalTime::resolve('2026-11-01', '01:45', new DateTimeZone('UTC'), Occurrence::Later)->format('c'));
        self::assertSame('2026-07-01T10:00:00+00:00', LocalTime::resolve('2026-07-01', '12:00', new DateTimeZone('+02:00'))->format('c'));
    }

    public function testAHalfHourRepeatedOnLordHowe(): void
    {
        $lordHowe = new DateTimeZone('Australia/Lord_Howe');

        self::assertSame('2026-04-04T14:45:00+00:00', LocalTime::resolve('2026-04-05', '01:45', $lordHowe)->format('c'));
        self::assertSame('2026-04-04T15:15:00+00:00', LocalTime::resolve('2026-04-05', '01:45', $lordHowe, Occurrence::Later)->format('c'));
        self::assertFalse(LocalTime::isRepeated('2026-04-05', '01:29', $lordHowe));
    }

    public function testTheHourSkippedWhenTheClocksSpringForwardIsRefused(): void
    {
        $toronto = new DateTimeZone('America/Toronto');

        self::assertFalse(LocalTime::isRepeated('2026-03-08', '02:30', $toronto));
        self::assertSame('2026-03-08T07:00:00+00:00', LocalTime::resolve('2026-03-08', '03:00', $toronto)->format('c'));
        self::assertSame('2026-03-08T06:59:00+00:00', LocalTime::resolve('2026-03-08', '01:59', $toronto)->format('c'));

        $this->expectExceptionObject(InvalidShift::because('The time is skipped in the time zone that day, when the clocks spring forward.'));
        LocalTime::resolve('2026-03-08', '02:30', $toronto, Occurrence::Later);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function malformed(): iterable
    {
        yield 'an hour of 24' => ['2026-11-01', '24:00', 'A time is written HH:MM, from 00:00 to 23:59.'];
        yield 'a minute of 60' => ['2026-11-01', '01:60', 'A time is written HH:MM, from 00:00 to 23:59.'];
        yield 'three digits' => ['2026-11-01', '101:45', 'A time is written HH:MM, from 00:00 to 23:59.'];
        yield 'one digit' => ['2026-11-01', '1:45', 'A time is written HH:MM, from 00:00 to 23:59.'];
        yield 'seconds' => ['2026-11-01', '01:45:00', 'A time is written HH:MM, from 00:00 to 23:59.'];
        yield 'a line break' => ['2026-11-01', "01:45\n", 'A time is written HH:MM, from 00:00 to 23:59.'];
        yield 'a day that does not exist' => ['2026-02-30', '01:45', 'A date is written YYYY-MM-DD.'];
        yield 'a short day' => ['2026-11-1', '01:45', 'A date is written YYYY-MM-DD.'];
        yield 'words' => ['tomorrow', '01:45', 'A date is written YYYY-MM-DD.'];
    }

    #[DataProvider('malformed')]
    public function testAMalformedDateOrTimeIsRefused(string $date, string $time, string $message): void
    {
        $this->expectExceptionObject(InvalidShift::because($message));
        LocalTime::isRepeated($date, $time, new DateTimeZone('America/Toronto'));
    }

    public function testTheDayAndTheTimeAloneAreChecked(): void
    {
        self::assertSame('2026-11-01T00:00:00+00:00', LocalTime::date('2026-11-01')->format('c'));
        self::assertSame('23:59', LocalTime::time('23:59'));
        self::assertSame('00:00', LocalTime::time('00:00'));
        self::assertSame('19:05', LocalTime::time('19:05'));

        $this->expectException(InvalidShift::class);
        LocalTime::time('20:5');
    }
}
