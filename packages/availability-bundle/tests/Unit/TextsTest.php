<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Availability\Holidays\FeedProblem;
use Phil\AvailabilityBundle\Infrastructure\Form\DayHoursText;
use Phil\AvailabilityBundle\Infrastructure\Twig\LocalTime;
use Phil\OpeningHours\Exception\OpeningHoursException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DayHoursText::class)]
#[CoversClass(LocalTime::class)]
final class TextsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<array{int, int}>}>
     */
    public static function hours(): iterable
    {
        yield 'two ranges' => ['09:00-12:00, 13:00-17:00', [[540, 720], [780, 1020]]];
        yield 'past midnight' => ['20:00-02:00', [[1200, 1560]]];
        yield 'up to midnight' => ['20:00-24:00', [[1200, 1440]]];
        yield 'to the last minute' => ['09:01-23:59', [[541, 1439]]];
        yield 'closed' => ['', []];
    }

    /**
     * @param list<array{int, int}> $minutes
     */
    #[DataProvider('hours')]
    public function testTheHoursOfADay(string $text, array $minutes): void
    {
        self::assertSame($minutes, DayHoursText::parse($text));
        self::assertSame($text, DayHoursText::of($minutes));
    }

    public function testHoursThatOverlap(): void
    {
        $this->expectException(OpeningHoursException::class);
        DayHoursText::parse('09:00-12:00, 11:00-13:00');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function moments(): iterable
    {
        yield 'an ordinary time' => ['2027-07-01T16:00:00Z', 'America/Toronto', '2027-07-01 12:00'];
        yield 'the first 01:30 of Toronto' => ['2027-11-07T05:30:00Z', 'America/Toronto', '2027-11-07 01:30 -04:00'];
        yield 'the second' => ['2027-11-07T06:30:00Z', 'America/Toronto', '2027-11-07 01:30 -05:00'];
        yield 'after it' => ['2027-11-07T07:00:00Z', 'America/Toronto', '2027-11-07 02:00'];
        yield 'half an hour twice, on Lord Howe' => ['2027-04-03T14:45:00Z', 'Australia/Lord_Howe', '2027-04-04 01:45 +11:00'];
    }

    #[DataProvider('moments')]
    public function testATimeShownTwiceCarriesItsOffset(string $moment, string $zone, string $text): void
    {
        self::assertSame($text, LocalTime::text(new DateTimeImmutable($moment), new DateTimeZone($zone)));
    }

    public function testAnUnknownFailureIsNeverShown(): void
    {
        self::assertSame(FeedProblem::TooLarge, FeedProblem::of('too-large'));
        self::assertSame(FeedProblem::Other, FeedProblem::of('https://calendar.example/secret.ics'));
    }
}
