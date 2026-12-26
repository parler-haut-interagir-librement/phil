<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\TimelineBundle\Domain\Exception\InvalidDate;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\Precision;
use Phil\TimelineBundle\Domain\Qualifier;
use Phil\TimelineBundle\Domain\Season;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FuzzyDate::class)]
#[CoversClass(Season::class)]
#[CoversClass(InvalidDate::class)]
#[CoversClass(Precision::class)]
final class FuzzyDateTest extends TestCase
{
    /**
     * @return iterable<string, array{string, Precision, Qualifier, int, ?int, ?int, ?int, ?int}>
     */
    public static function texts(): iterable
    {
        yield 'a year' => ['1820', Precision::Year, Qualifier::Exact, 1820, null, null, null, null];
        yield 'a month' => ['1820-05', Precision::Month, Qualifier::Exact, 1820, 5, null, null, null];
        yield 'a day' => ['1820-05-14', Precision::Day, Qualifier::Exact, 1820, 5, 14, null, null];
        yield 'a minute' => ['1820-05-14T09:30', Precision::Minute, Qualifier::Exact, 1820, 5, 14, 9, 30];
        yield 'a decade' => ['182X', Precision::Decade, Qualifier::Exact, 1820, null, null, null, null];
        yield 'a century' => ['18XX', Precision::Century, Qualifier::Exact, 1800, null, null, null, null];
        yield 'about' => ['1820~', Precision::Year, Qualifier::Circa, 1820, null, null, null, null];
        yield 'on or before' => ['..1820-05', Precision::Month, Qualifier::Before, 1820, 5, null, null, null];
        yield 'on or after' => ['182X..', Precision::Decade, Qualifier::After, 1820, null, null, null, null];
        yield 'before the common era' => ['-0043-03-15', Precision::Day, Qualifier::Exact, -43, 3, 15, null, null];
        yield 'year 0' => ['0000', Precision::Year, Qualifier::Exact, 0, null, null, null, null];
        yield 'the first century' => ['00XX', Precision::Century, Qualifier::Exact, 0, null, null, null, null];
        yield 'the last minute' => ['9999-12-31T23:59', Precision::Minute, Qualifier::Exact, 9999, 12, 31, 23, 59];
        yield 'the first year' => ['-9999', Precision::Year, Qualifier::Exact, -9999, null, null, null, null];
        yield 'a leap day' => ['2000-02-29', Precision::Day, Qualifier::Exact, 2000, 2, 29, null, null];
        yield 'a leap day before the era' => ['-0004-02-29', Precision::Day, Qualifier::Exact, -4, 2, 29, null, null];
        yield 'more minutes than hours' => ['1820-05-14T10:05', Precision::Minute, Qualifier::Exact, 1820, 5, 14, 10, 5];
        yield 'midnight' => ['1820-05-14T00:00~', Precision::Minute, Qualifier::Circa, 1820, 5, 14, 0, 0];
    }

    #[DataProvider('texts')]
    public function testATextIsReadAndWrittenBack(string $text, Precision $precision, Qualifier $qualifier, int $year, ?int $month, ?int $day, ?int $hour, ?int $minute): void
    {
        $date = FuzzyDate::parse($text);

        self::assertSame($precision, $date->precision);
        self::assertSame($qualifier, $date->qualifier);
        self::assertSame([$year, $month, $day, $hour, $minute], [$date->year, $date->month, $date->day, $date->hour(), $date->minute()]);
        self::assertSame($text, $date->toString());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notDates(): iterable
    {
        yield 'empty' => [''];
        yield 'three digits' => ['820'];
        yield 'five digits' => ['18200'];
        yield 'month 13' => ['1820-13'];
        yield 'before the seasons' => ['1820-20'];
        yield 'a northern season of EDTF level 2' => ['1820-25'];
        yield 'between the two hemispheres' => ['1820-28'];
        yield 'after the seasons' => ['1820-33'];
        yield 'a day of a season' => ['1820-21-05'];
        yield 'month 0' => ['1820-00'];
        yield 'day 0' => ['1820-05-00'];
        yield 'day 32' => ['1820-05-32'];
        yield 'April 31' => ['1820-04-31'];
        yield 'February 29 of a common year' => ['1900-02-29'];
        yield 'February 30 of a leap year' => ['2000-02-30'];
        yield 'February 29 of a common year before the era' => ['-0001-02-29'];
        yield 'hour 24' => ['1820-05-14T24:00'];
        yield 'minute 60' => ['1820-05-14T09:60'];
        yield 'seconds' => ['1820-05-14T09:30:00'];
        yield 'a time without a day' => ['1820-05T09:30'];
        yield 'two qualifiers' => ['..1820~'];
        yield 'before and after' => ['..1820..'];
        yield 'about and after' => ['1820~..'];
        yield 'minus zero' => ['-0000'];
        yield 'a negative decade' => ['-182X'];
        yield 'a space before' => [' 1820'];
        yield 'a newline after' => ["1820\n"];
        yield 'a lowercase x' => ['18xx'];
        yield 'Arabic-Indic digits' => ['١٨٢٠'];
        yield 'too long' => ['1820-05-14T09:30~~~~~~~~~'];
    }

    #[DataProvider('notDates')]
    public function testATextOutsideTheNotationIsRefused(string $text): void
    {
        $this->expectException(InvalidDate::class);

        FuzzyDate::parse($text);
    }

    public function testTheLongestTextIsRead(): void
    {
        self::assertSame(FuzzyDate::MAX_LENGTH, \strlen('..-9999-12-31T23:59'));
        self::assertSame('..-9999-12-31T23:59', FuzzyDate::parse('..-9999-12-31T23:59')->toString());
    }

    public function testTheRefusalQuotesTheTextShortened(): void
    {
        try {
            FuzzyDate::parse(str_repeat('a', 60));
            self::fail('The text is refused.');
        } catch (InvalidDate $invalidDate) {
            self::assertStringContainsString('"'.str_repeat('a', 39).'…"', $invalidDate->getMessage());
        }
    }

    public function testMinusZeroIsRefusedWithItsReason(): void
    {
        $this->expectExceptionMessageIsOrContains('Year 0 is written 0000');

        FuzzyDate::parse('-0000');
    }

    public function testTwoQualifiersAreRefusedWithTheirReason(): void
    {
        $this->expectExceptionMessageIsOrContains('one of them at most');

        FuzzyDate::parse('..1820~');
    }

    /**
     * @return iterable<string, array{int, ?int, ?int, ?int, ?int, string}>
     */
    public static function wrongParts(): iterable
    {
        yield 'a year after 9999' => [10000, null, null, null, null, 'A year runs from -9999 to 9999.'];
        yield 'a year before -9999' => [-10000, null, null, null, null, 'A year runs from -9999 to 9999.'];
        yield 'an hour without its minute' => [1820, 5, 14, 9, null, 'An hour comes with its minute.'];
        yield 'a minute without its hour' => [1820, 5, 14, null, 30, 'An hour comes with its minute.'];
        yield 'a day without its month' => [1820, null, 14, null, null, 'A day comes with its month, an hour with its day.'];
        yield 'an hour without its day' => [1820, 5, null, 9, 30, 'A day comes with its month, an hour with its day.'];
        yield 'month 0' => [1820, 0, null, null, null, 'A month runs from 1 to 12.'];
        yield 'month 13' => [1820, 13, null, null, null, 'A month runs from 1 to 12.'];
        yield 'day 0' => [1820, 5, 0, null, null, 'The month 1820-05 has no day 0.'];
        yield 'day 32' => [1820, 5, 32, null, null, 'The month 1820-05 has no day 32.'];
        yield 'hour -1' => [1820, 5, 14, -1, 0, 'An hour runs from 0 to 23, a minute from 0 to 59.'];
        yield 'hour 24' => [1820, 5, 14, 24, 0, 'An hour runs from 0 to 23, a minute from 0 to 59.'];
        yield 'minute -1' => [1820, 5, 14, 9, -1, 'An hour runs from 0 to 23, a minute from 0 to 59.'];
        yield 'minute 60' => [1820, 5, 14, 9, 60, 'An hour runs from 0 to 23, a minute from 0 to 59.'];
    }

    #[DataProvider('wrongParts')]
    public function testWrongPartsAreRefused(int $year, ?int $month, ?int $day, ?int $hour, ?int $minute, string $message): void
    {
        $this->expectException(InvalidDate::class);
        $this->expectExceptionMessageIsOrContains($message);

        FuzzyDate::of($year, $month, $day, $hour, $minute);
    }

    public function testTheBoundsOfEachPartAreAccepted(): void
    {
        self::assertSame('9999-12-31T23:59', FuzzyDate::of(9999, 12, 31, 23, 59)->toString());
        self::assertSame('-9999-01-01T00:00', FuzzyDate::of(-9999, 1, 1, 0, 0)->toString());
        self::assertSame('1820..', FuzzyDate::of(1820, qualifier: Qualifier::After)->toString());
    }

    public function testDecadesAndCenturiesRoundTheYearDown(): void
    {
        self::assertSame('182X', FuzzyDate::decade(1827)->toString());
        self::assertSame('182X~', FuzzyDate::decade(1820, Qualifier::Circa)->toString());
        self::assertSame('18XX', FuzzyDate::century(1899)->toString());
        self::assertSame('..18XX', FuzzyDate::century(1800, Qualifier::Before)->toString());
        self::assertSame('000X', FuzzyDate::decade(0)->toString());
        self::assertSame('999X', FuzzyDate::decade(9999)->toString());
        self::assertSame('99XX', FuzzyDate::century(9999)->toString());
    }

    public function testASeasonIsReadAndWrittenBack(): void
    {
        foreach (Season::cases() as $season) {
            $text = '-0043-'.$season->value.'~';
            $date = FuzzyDate::parse($text);

            self::assertSame([-43, null, $season, Precision::Season, Qualifier::Circa], [$date->year, $date->month, $date->season, $date->precision, $date->qualifier]);
            self::assertSame($text, $date->toString());
            self::assertTrue($date->equals(FuzzyDate::season(-43, $season, Qualifier::Circa)));
        }

        self::assertSame('..2001-21', FuzzyDate::season(2001, Season::Spring)->withQualifier(Qualifier::Before)->toString());
        self::assertNull(FuzzyDate::parse('2001-05')->season);
    }

    public function testTheSeasonOfAYearOutOfRangeIsRefused(): void
    {
        $this->expectException(InvalidDate::class);

        FuzzyDate::season(10000, Season::Winter);
    }

    public function testEachMonthIsInTheSeasonThatCoversIt(): void
    {
        foreach (range(1, 12) as $month) {
            $first = Season::ofMonth($month)->firstMonth();

            self::assertContains($month, [$first, $first + 1, $first + 2]);
            self::assertLessThan(25, Season::ofMonth($month)->value);
        }
    }

    public function testADecadeBeforeYear0IsRefused(): void
    {
        $this->expectException(InvalidDate::class);
        $this->expectExceptionMessageIsOrContains('A decade or a century starts between year 0 and year 9999.');

        FuzzyDate::decade(-1);
    }

    public function testACenturyAfter9999IsRefused(): void
    {
        $this->expectException(InvalidDate::class);

        FuzzyDate::century(10000);
    }

    public function testTheDateOfAMomentIsReadInItsTimeZone(): void
    {
        $moment = new DateTimeImmutable('2026-12-04 23:30', new DateTimeZone('America/Toronto'));

        self::assertSame('2026-12-04', FuzzyDate::fromDateTime($moment)->toString());
        self::assertSame('2026-12-04T23:30', FuzzyDate::fromDateTime($moment, Precision::Minute)->toString());
        self::assertSame('2026-12', FuzzyDate::fromDateTime($moment, Precision::Month)->toString());
        self::assertSame('2026-23', FuzzyDate::fromDateTime($moment, Precision::Season)->toString());
        self::assertSame('2026', FuzzyDate::fromDateTime($moment, Precision::Year)->toString());
        self::assertSame('202X', FuzzyDate::fromDateTime($moment, Precision::Decade)->toString());
        self::assertSame('20XX', FuzzyDate::fromDateTime($moment, Precision::Century)->toString());
        self::assertSame('2026-01-05T07:05', FuzzyDate::fromDateTime(new DateTimeImmutable('2026-01-05 07:05'), Precision::Minute)->toString());
    }

    public function testAQualifierIsChanged(): void
    {
        $date = FuzzyDate::parse('1820-05-14T09:30');

        self::assertSame('1820-05-14T09:30~', $date->withQualifier(Qualifier::Circa)->toString());
        self::assertSame('1820-05-14T09:30', $date->withQualifier(Qualifier::Circa)->withQualifier(Qualifier::Exact)->toString());
        self::assertSame('..182X', FuzzyDate::parse('182X')->withQualifier(Qualifier::Before)->toString());
    }

    public function testTheMachineReadableDateIsWhatHtmlSays(): void
    {
        self::assertSame('1820', FuzzyDate::parse('1820~')->machineReadable());
        self::assertSame('1820-05', FuzzyDate::parse('..1820-05')->machineReadable());
        self::assertSame('1820-05-14', FuzzyDate::parse('1820-05-14..')->machineReadable());
        self::assertSame('1820-05-14T09:30', FuzzyDate::parse('1820-05-14T09:30')->machineReadable());
        self::assertSame('0001', FuzzyDate::parse('0001')->machineReadable());
        self::assertNull(FuzzyDate::parse('0000')->machineReadable());
        self::assertNull(FuzzyDate::parse('182X')->machineReadable());
        self::assertNull(FuzzyDate::parse('18XX')->machineReadable());
        self::assertNull(FuzzyDate::parse('1820-21')->machineReadable());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function spans(): iterable
    {
        yield 'the epoch' => ['1970-01-01', '1970-01-01T00:00', '1970-01-01T23:59'];
        yield 'a minute' => ['1970-01-01T09:30', '1970-01-01T09:30', '1970-01-01T09:30'];
        yield 'a month of 30 days' => ['1820-04', '1820-04-01T00:00', '1820-04-30T23:59'];
        yield 'a leap February' => ['2000-02', '2000-02-01T00:00', '2000-02-29T23:59'];
        yield 'a common February' => ['1900-02', '1900-02-01T00:00', '1900-02-28T23:59'];
        yield 'a year' => ['1820', '1820-01-01T00:00', '1820-12-31T23:59'];
        yield 'a spring' => ['1820-21', '1820-04-01T00:00', '1820-06-30T23:59'];
        yield 'a summer' => ['1820-22', '1820-07-01T00:00', '1820-09-30T23:59'];
        yield 'an autumn' => ['1820-23', '1820-10-01T00:00', '1820-12-31T23:59'];
        yield 'a winter' => ['1820-24', '1820-01-01T00:00', '1820-03-31T23:59'];
        yield 'a southern spring' => ['1820-29', '1820-10-01T00:00', '1820-12-31T23:59'];
        yield 'a southern summer' => ['1820-30', '1820-01-01T00:00', '1820-03-31T23:59'];
        yield 'a southern autumn' => ['1820-31', '1820-04-01T00:00', '1820-06-30T23:59'];
        yield 'a southern winter' => ['1820-32', '1820-07-01T00:00', '1820-09-30T23:59'];
        yield 'a decade' => ['182X', '1820-01-01T00:00', '1829-12-31T23:59'];
        yield 'a century' => ['18XX', '1800-01-01T00:00', '1899-12-31T23:59'];
        yield 'a March' => ['2026-03', '2026-03-01T00:00', '2026-03-31T23:59'];
        yield 'before the era' => ['-0043-03-15', '-0043-03-15T00:00', '-0043-03-15T23:59'];
        yield 'a December' => ['-0401-12', '-0401-12-01T00:00', '-0401-12-31T23:59'];
    }

    #[DataProvider('spans')]
    public function testTheMinutesOfADateRunFromItsFirstToItsLast(string $text, string $first, string $last): void
    {
        $date = FuzzyDate::parse($text);

        self::assertSame($this->minutes($first), $date->firstMinute());
        self::assertSame($this->minutes($last), $date->lastMinute());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function days(): iterable
    {
        foreach (['2023', '2024', '1900', '2000', '0000', '-0001', '-0400'] as $year) {
            foreach (range(1, 12) as $month) {
                yield $year.'-'.$month => [\sprintf('%s-%02d', $year, $month)];
            }
        }

        foreach (['0001-01-15', '0000-03-01', '-0399-01-15', '-0400-03-01', '-0401-03-01', '1600-03-01', '1900-03-01', '2100-03-01', '2400-02-29', '9999-12-31', '-9999-01-01', '1969-12-31', '1970-01-01', '0400-01-01', '0399-12-31'] as $day) {
            yield $day => [$day];
        }
    }

    #[DataProvider('days')]
    public function testTheMinutesAreThoseOfTheGregorianCalendar(string $text): void
    {
        $date = FuzzyDate::parse($text);
        $first = substr($text.'-01', 0, \strlen(ltrim($text, '-')) < 10 ? \strlen($text) + 3 : \strlen($text));
        $month = (int) explode('-', ltrim($text, '-'))[1];
        $year = (int) explode('-', $text)[str_starts_with($text, '-') ? 1 : 0] * (str_starts_with($text, '-') ? -1 : 1);
        $lastDay = \strlen(ltrim($text, '-')) < 10 ? (int) new DateTimeImmutable('1970-01-01', new DateTimeZone('UTC'))->setDate($year, $month + 1, 0)->format('j') : (int) explode('-', ltrim($text, '-'))[2];

        self::assertSame(self::minutes($first.'T00:00'), $date->firstMinute());
        self::assertSame(self::minutes(\sprintf('%s%04d-%02d-%02dT23:59', $year < 0 ? '-' : '', abs($year), $month, $lastDay)), $date->lastMinute());
    }

    public function testEveryLastDayOfAMonthIsADay(): void
    {
        foreach (['2023', '2024'] as $year) {
            foreach (range(1, 12) as $month) {
                $last = (int) new DateTimeImmutable(\sprintf('%s-%02d-01', $year, $month))->format('t');
                self::assertSame($last, FuzzyDate::of((int) $year, $month, $last)->day);

                try {
                    FuzzyDate::of((int) $year, $month, $last + 1);
                    self::fail(\sprintf('%s-%02d has no day %d.', $year, $month, $last + 1));
                } catch (InvalidDate) {
                    self::addToAssertionCount(1);
                }
            }
        }
    }

    public function testTheMinutesCountFromTheEpoch(): void
    {
        self::assertSame(0, FuzzyDate::parse('1970-01-01T00:00')->firstMinute());
        self::assertSame(-1440, FuzzyDate::parse('1969-12-31')->firstMinute());
        self::assertSame(1440 * 59, FuzzyDate::parse('1970-03-01')->firstMinute());
        self::assertSame(1440 * 58, FuzzyDate::parse('1970-02-28')->firstMinute());
    }

    public function testADateSortsAtItsFirstMinuteOrAfterItsLast(): void
    {
        self::assertSame(FuzzyDate::parse('1820')->firstMinute(), FuzzyDate::parse('..1820')->sortKey());
        self::assertSame(FuzzyDate::parse('1820')->firstMinute(), FuzzyDate::parse('1820~')->sortKey());
        self::assertSame(FuzzyDate::parse('1821')->firstMinute(), FuzzyDate::parse('1820..')->sortKey());
    }

    public function testDatesSortByMinuteThenQualifierThenPrecision(): void
    {
        $texts = ['1820..', '1821-01-01', '1820-05-14', '1820', '..1820', '182X', '1820-01-01', '1820-01', '1819-12-31T23:59', '1820~', '1820-04', '1820-21', '1820-24'];
        $dates = array_map(FuzzyDate::parse(...), $texts);
        usort($dates, static fn (FuzzyDate $a, FuzzyDate $b): int => $a->compare($b));

        self::assertSame(
            ['1819-12-31T23:59', '..1820', '182X', '1820', '1820~', '1820-24', '1820-01', '1820-01-01', '1820-21', '1820-04', '1820-05-14', '1821-01-01', '1820..'],
            array_map(static fn (FuzzyDate $date): string => $date->toString(), $dates),
        );
    }

    public function testCompareAnswersMinusOneZeroOrOne(): void
    {
        $date = FuzzyDate::parse('1820');

        self::assertSame(0, $date->compare(FuzzyDate::parse('1820')));
        self::assertSame(-1, $date->compare(FuzzyDate::parse('1820-01')));
        self::assertSame(1, FuzzyDate::parse('1820-01')->compare($date));
        self::assertSame(-1, FuzzyDate::parse('..1820')->compare($date));
        self::assertSame(1, $date->compare(FuzzyDate::parse('..1820')));
        self::assertSame(0, $date->compare(FuzzyDate::parse('1820~')));
    }

    public function testEqualDatesHaveTheSameText(): void
    {
        self::assertTrue(FuzzyDate::parse('1820~')->equals(FuzzyDate::of(1820, qualifier: Qualifier::Circa)));
        self::assertFalse(FuzzyDate::parse('1820~')->equals(FuzzyDate::parse('1820')));
    }

    public function testThePrecisionsRankFromTheCoarsest(): void
    {
        self::assertSame([0, 1, 2, 3, 4, 5, 6], array_map(static fn (Precision $precision): int => $precision->rank(), Precision::cases()));
    }

    private function minutes(string $moment): int
    {
        $negative = str_starts_with($moment, '-');
        [$date, $time] = explode('T', ltrim($moment, '-'));
        [$year, $month, $day] = array_map(intval(...), explode('-', $date));
        [$hour, $minute] = array_map(intval(...), explode(':', $time));
        $instant = new DateTimeImmutable('1970-01-01', new DateTimeZone('UTC'))
            ->setDate($negative ? -$year : $year, $month, $day)
            ->setTime($hour, $minute);

        return intdiv($instant->getTimestamp(), 60);
    }
}
