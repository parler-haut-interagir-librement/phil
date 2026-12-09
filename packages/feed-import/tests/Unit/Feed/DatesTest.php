<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Unit\Feed;

use Phil\FeedImport\Feed\Dates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Dates::class)]
final class DatesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function read(): iterable
    {
        yield 'RFC 3339 in UTC' => ['2026-12-05T10:20:30Z', '2026-12-05T10:20:30+00:00'];
        yield 'RFC 3339 with an offset' => ['2026-12-05T10:20:30-05:00', '2026-12-05T15:20:30+00:00'];
        yield 'an offset without a colon' => ['2026-12-05T10:20:30+0130', '2026-12-05T08:50:30+00:00'];
        yield 'a lowercase t and z' => ['2026-12-05t10:20:30z', '2026-12-05T10:20:30+00:00'];
        yield 'a space for the T' => ['2026-12-05 10:20:30', '2026-12-05T10:20:30+00:00'];
        yield 'fractions of a second' => ['2026-12-05T10:20:30.123456789Z', '2026-12-05T10:20:30+00:00'];
        yield 'no second' => ['2026-12-05T10:20+02:00', '2026-12-05T08:20:00+00:00'];
        yield 'a date alone' => ['2026-12-05', '2026-12-05T00:00:00+00:00'];
        yield 'a leap second, held to 59' => ['2016-12-31T23:59:60Z', '2016-12-31T23:59:59+00:00'];
        yield 'RFC 822' => ['Sat, 05 Dec 2026 10:20:30 GMT', '2026-12-05T10:20:30+00:00'];
        yield 'RFC 822 with an offset' => ['Sat, 05 Dec 2026 10:20:30 +0200', '2026-12-05T08:20:30+00:00'];
        yield 'a named zone' => ['Sat, 05 Dec 2026 10:20:30 EST', '2026-12-05T15:20:30+00:00'];
        yield 'a summer zone' => ['Sat, 05 Dec 2026 10:20:30 pdt', '2026-12-05T17:20:30+00:00'];
        yield 'an unknown zone, as UTC' => ['Sat, 05 Dec 2026 10:20:30 XYZ', '2026-12-05T10:20:30+00:00'];
        yield 'no zone' => ['05 Dec 2026 10:20:30', '2026-12-05T10:20:30+00:00'];
        yield 'no day name, one-digit day, no second' => ['5 Dec 2026 9:05 UT', '2026-12-05T09:05:00+00:00'];
        yield 'a full day name without a comma' => ['Saturday 05 December 2026 10:20:30 Z', '2026-12-05T10:20:30+00:00'];
        yield 'a month with a dot' => ['05 Dec. 2026 10:20:30 UTC', '2026-12-05T10:20:30+00:00'];
        yield 'a two-digit year of this century' => ['05 Dec 26 10:20:30 GMT', '2026-12-05T10:20:30+00:00'];
        yield 'a two-digit year of the last' => ['05 Dec 99 10:20:30 GMT', '1999-12-05T10:20:30+00:00'];
        yield 'the first year read in this century' => ['05 Dec 49 10:20:30 GMT', '2049-12-05T10:20:30+00:00'];
        yield 'the first year read in the last' => ['05 Dec 50 10:20:30 GMT', '1950-12-05T10:20:30+00:00'];
        yield 'spaces around' => ["  2026-12-05T10:20:30Z\n", '2026-12-05T10:20:30+00:00'];
        yield 'an offset of 23:59' => ['2026-12-05T10:20:30+23:59', '2026-12-04T10:21:30+00:00'];
    }

    #[DataProvider('read')]
    public function testItReads(string $text, string $expected): void
    {
        $date = Dates::parse($text);

        self::assertNotNull($date);
        self::assertSame($expected, $date->format(\DATE_ATOM));
        self::assertSame('UTC', $date->getTimezone()->getName());
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function unread(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'words' => ['yesterday'];
        yield 'a day that does not exist' => ['2026-02-30'];
        yield 'a month that does not exist' => ['2026-13-01'];
        yield 'hour 24' => ['2026-12-05T24:00:00Z'];
        yield 'minute 60' => ['2026-12-05T10:60:00Z'];
        yield 'second 61' => ['2026-12-05T10:20:61Z'];
        yield 'an unknown month' => ['05 Foo 2026 10:20:30 GMT'];
        yield 'a three-digit year' => ['05 Dec 202 10:20:30 GMT'];
        yield 'text after the date' => ['2026-12-05T10:20:30Z and more'];
        yield 'text before the date' => ['on 2026-12-05'];
        yield 'RFC 822 with text after' => ['Sat, 05 Dec 2026 10:20:30 GMT!'];
    }

    #[DataProvider('unread')]
    public function testItLeavesUnread(?string $text): void
    {
        self::assertNull(Dates::parse($text));
    }

    public function testAnOffsetOutOfRangeIsReadAsUtc(): void
    {
        self::assertSame('2026-12-05T10:20:30+00:00', Dates::parse('2026-12-05T10:20:30+24:00')?->format(\DATE_ATOM));
        self::assertSame('2026-12-05T10:20:30+00:00', Dates::parse('2026-12-05T10:20:30+05:60')?->format(\DATE_ATOM));
        self::assertSame('2026-12-05T10:20:30+00:00', Dates::parse('Sat, 05 Dec 2026 10:20:30 +9999')?->format(\DATE_ATOM));
    }
}
