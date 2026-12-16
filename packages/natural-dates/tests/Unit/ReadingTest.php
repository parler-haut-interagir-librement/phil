<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\NaturalDates\ConfirmedDate;
use Phil\NaturalDates\DateReader;
use Phil\NaturalDates\Exception\ImpreciseDate;
use Phil\NaturalDates\Exception\InvalidChoice;
use Phil\NaturalDates\Exception\StaleConfirmation;
use Phil\NaturalDates\Internal\Calendar;
use Phil\NaturalDates\Internal\Layout;
use Phil\NaturalDates\Language\English;
use Phil\NaturalDates\Language\French;
use Phil\NaturalDates\Precision;
use Phil\NaturalDates\Reading;
use Phil\NaturalDates\Season;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Reading::class)]
#[CoversClass(ConfirmedDate::class)]
#[CoversClass(Calendar::class)]
#[CoversClass(Layout::class)]
#[CoversClass(French::class)]
#[CoversClass(English::class)]
#[CoversClass(Season::class)]
final class ReadingTest extends TestCase
{
    public function testAMomentIsOneMinute(): void
    {
        $reading = $this->read('demain 19 h');

        self::assertTrue($reading->isMoment());
        self::assertSame('2026-11-13 19:00', $reading->moment()->format('Y-m-d H:i'));
        self::assertSame('vendredi 13 novembre, 19 h 00', $reading->describe());
    }

    public function testAPeriodOrAnIntervalIsNoMoment(): void
    {
        self::assertFalse($this->read('samedi de 13 h à 17 h')->isMoment());
        self::assertFalse($this->read('demain')->isMoment());

        $this->expectExceptionObject(new ImpreciseDate('"au printemps" names a period, not a moment: ask for a day and a time within it.'));

        $this->read('au printemps')->moment();
    }

    public function testAReadingEndsAfterItStarts(): void
    {
        $moment = new DateTimeImmutable('2026-11-13 19:00', new DateTimeZone(Context::TIMEZONE));

        $this->expectExceptionObject(new InvalidChoice('A reading ends after it starts.'));

        new Reading('demain', $moment, $moment, Precision::Minute, false, new French(), $moment);
    }

    public function testThePersonChoosesADayWithinAPeriod(): void
    {
        $spring = $this->read('au printemps');
        $day = $spring->withDay(new DateTimeImmutable('2027-04-10 23:30', new DateTimeZone('UTC')));

        self::assertSame(['au printemps', '2027-04-10 00:00', '2027-04-11 00:00', Precision::Day, false, 'Samedi 10 avril 2027 ?'], [$day->text, $day->start->format('Y-m-d H:i'), $day->end->format('Y-m-d H:i'), $day->precision, $day->isInterval, str_replace("\u{202F}", ' ', $day->question())]);
        self::assertSame($spring->reference, $day->reference);
        self::assertSame('2027-03-01', $spring->withDay(new DateTimeImmutable('2027-03-01'))->start->format('Y-m-d'));
        self::assertSame('2027-05-31', $spring->withDay(new DateTimeImmutable('2027-05-31'))->start->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function daysOutsideTheSpring(): iterable
    {
        yield 'the day before' => ['2027-02-28'];
        yield 'the day after' => ['2027-06-01'];
    }

    public function testNoWholeDayFitsWithinAFewHours(): void
    {
        $this->expectExceptionObject(new InvalidChoice('The day 2026-11-14 is not within "samedi de 13 h à 17 h".'));

        $this->read('samedi de 13 h à 17 h')->withDay(new DateTimeImmutable('2026-11-14'));
    }

    #[DataProvider('daysOutsideTheSpring')]
    public function testADayOutsideThePeriodIsRefused(string $day): void
    {
        $this->expectExceptionObject(new InvalidChoice(\sprintf('The day %s is not within "au printemps".', $day)));

        $this->read('au printemps')->withDay(new DateTimeImmutable($day));
    }

    public function testThePersonChoosesATimeOnTheDayRead(): void
    {
        $moment = $this->read('demain')->withTime(19, 30);

        self::assertSame(['demain', '2026-11-13 19:30', '2026-11-13 19:31', Precision::Minute, false], [$moment->text, $moment->start->format('Y-m-d H:i'), $moment->end->format('Y-m-d H:i'), $moment->precision, $moment->isInterval]);
        self::assertSame('2026-11-13 00:00', $this->read('demain')->withTime(0)->start->format('Y-m-d H:i'));
        self::assertSame('2026-11-13 23:59', $this->read('demain')->withTime(23, 59)->start->format('Y-m-d H:i'));
        self::assertSame('2026-11-13 06:00', $this->read('demain matin')->withTime(6)->start->format('Y-m-d H:i'));
        self::assertSame('2026-11-13 11:59', $this->read('demain matin')->withTime(11, 59)->start->format('Y-m-d H:i'));
    }

    /**
     * @return iterable<string, array{string, int, int, string}>
     */
    public static function refusedTimes(): iterable
    {
        yield 'a week' => ['la semaine prochaine', 9, 0, '"la semaine prochaine" names no single day to choose a time on.'];
        yield 'a moment' => ['demain 19 h', 9, 0, '"demain 19 h" names no single day to choose a time on.'];
        yield 'an interval' => ['du 14 au 16 novembre', 9, 0, '"du 14 au 16 novembre" names no single day to choose a time on.'];
        yield 'one interval day' => ['de demain à demain', 9, 0, '"de demain à demain" names no single day to choose a time on.'];
        yield 'hour 24' => ['demain', 24, 0, '24:0 is not a time of the day.'];
        yield 'hour -1' => ['demain', -1, 0, '-1:0 is not a time of the day.'];
        yield 'minute 60' => ['demain', 9, 60, '9:60 is not a time of the day.'];
        yield 'minute -1' => ['demain', 9, -1, '9:-1 is not a time of the day.'];
        yield 'before the morning' => ['demain matin', 5, 59, '05:59 is not within "demain matin".'];
        yield 'after the morning' => ['demain matin', 12, 0, '12:00 is not within "demain matin".'];
        yield 'skipped by daylight saving time' => ['14 mars 2027', 2, 30, '02:30 is not within "14 mars 2027".'];
    }

    #[DataProvider('refusedTimes')]
    public function testATimeThatDoesNotFitIsRefused(string $text, int $hour, int $minute, string $message): void
    {
        $this->expectExceptionObject(new InvalidChoice($message));

        $this->read($text)->withTime($hour, $minute);
    }

    public function testTheConfirmationCarriesTheFingerprintOfTheReadingShown(): void
    {
        $reading = $this->read('jeudi prochain 19 h');
        $confirmed = $reading->confirm($this->read('jeudi prochain 19 h')->fingerprint());

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $reading->fingerprint());
        self::assertSame(['jeudi prochain 19 h', $reading->start, $reading->end, Precision::Minute, false], [$confirmed->text, $confirmed->start, $confirmed->end, $confirmed->precision, $confirmed->isInterval]);
        self::assertTrue($this->read('samedi de 13 h à 17 h')->confirm($this->read('samedi de 13 h à 17 h')->fingerprint())->isInterval);
    }

    public function testTheFingerprintChangesWithAnyPartOfTheReading(): void
    {
        $reading = $this->read('samedi de 13 h à 17 h');
        $toronto = new DateTimeZone(Context::TIMEZONE);
        $others = [
            new Reading('samedi', $reading->start, $reading->end, $reading->precision, true, $reading->language, $reading->reference),
            new Reading($reading->text, $reading->start->modify('+1 minute'), $reading->end, $reading->precision, true, $reading->language, $reading->reference),
            new Reading($reading->text, $reading->start, $reading->end->modify('+1 minute'), $reading->precision, true, $reading->language, $reading->reference),
            new Reading($reading->text, $reading->start, $reading->end, Precision::PartOfDay, true, $reading->language, $reading->reference),
            new Reading($reading->text, $reading->start, $reading->end, $reading->precision, false, $reading->language, $reading->reference),
            new Reading($reading->text, $reading->start->setTimezone(new DateTimeZone('America/New_York')), $reading->end->setTimezone(new DateTimeZone('America/New_York')), $reading->precision, true, $reading->language, $reading->reference),
        ];

        foreach ($others as $other) {
            self::assertNotSame($reading->fingerprint(), $other->fingerprint());
        }

        self::assertSame($reading->fingerprint(), new Reading($reading->text, $reading->start, $reading->end, $reading->precision, true, new English(), new DateTimeImmutable('2020-01-01', $toronto))->fingerprint());
    }

    public function testAConfirmationOfAnotherReadingIsRefused(): void
    {
        $beforeMidnight = new DateReader()->read('demain', Context::of(reference: '2026-11-12 23:59'));
        $afterMidnight = new DateReader()->read('demain', Context::of(reference: '2026-11-13 00:01'));

        $this->expectExceptionObject(new StaleConfirmation('The confirmation of "demain" was given for another reading: ask again.'));

        $afterMidnight->confirm($beforeMidnight->fingerprint());
    }

    /**
     * Readings no text gives, built by an application: each is said by its bounds.
     *
     * @return iterable<string, array{string, string, Precision, bool, string, string}>
     */
    public static function builtReadings(): iterable
    {
        yield 'a season not starting with one' => ['2027-04-01 00:00', '2027-07-01 00:00', Precision::Season, false, 'Du 1er avril au 30 juin 2027 ?', 'April 1 to June 30, 2027?'];
        yield 'a part of the day past midnight' => ['2026-11-13 22:00', '2026-11-14 02:00', Precision::PartOfDay, false, 'Du vendredi 13 novembre, 22 h 00, au samedi 14 novembre, 2 h 00 ?', 'From Friday, November 13, 10:00 PM to Saturday, November 14, 2:00 AM?'];
        yield 'a run of one day' => ['2026-11-13 00:00', '2026-11-14 00:00', Precision::Days, false, 'Vendredi 13 novembre ?', 'Friday, November 13?'];
        yield 'an interval of days ending next year' => ['2026-12-31 00:00', '2027-01-02 00:00', Precision::Day, true, 'Du 31 décembre 2026 au 1er janvier 2027 ?', 'December 31, 2026 to January 1, 2027?'];
        yield 'a month' => ['2027-01-01 00:00', '2027-02-01 00:00', Precision::Month, false, 'Janvier 2027 ?', 'January 2027?'];
        yield 'a year' => ['2027-01-01 00:00', '2028-01-01 00:00', Precision::Year, false, "L'année 2027 ?", '2027?'];
        yield 'a winter' => ['2027-12-01 00:00', '2028-03-01 00:00', Precision::Season, false, 'Hiver 2027-2028 ?', 'Winter 2027–2028?'];
        yield 'a summer' => ['2027-06-01 00:00', '2027-09-01 00:00', Precision::Season, false, 'Été 2027 ?', 'Summer 2027?'];
        yield 'from midnight' => ['2026-11-13 00:00', '2026-11-13 06:00', Precision::PartOfDay, false, 'Vendredi 13 novembre, de minuit à 6 h 00 ?', 'Friday, November 13, from midnight to 6:00 AM?'];
        yield 'two moments the same year, not this one' => ['2027-01-01 22:00', '2027-01-02 01:00', Precision::Minute, true, 'Du vendredi 1er janvier 2027, 22 h 00, au samedi 2 janvier 2027, 1 h 00 ?', 'From Friday, January 1, 2027, 10:00 PM to Saturday, January 2, 2027, 1:00 AM?'];
    }

    #[DataProvider('builtReadings')]
    public function testEveryReadingIsSaid(string $start, string $end, Precision $precision, bool $isInterval, string $french, string $english): void
    {
        $toronto = new DateTimeZone(Context::TIMEZONE);
        $reference = new DateTimeImmutable(Context::REFERENCE, $toronto);
        $bounds = [new DateTimeImmutable($start, $toronto), new DateTimeImmutable($end, $toronto)];

        self::assertSame(Context::question($french), new Reading('x', ...$bounds, precision: $precision, isInterval: $isInterval, language: new French(), reference: $reference)->question());
        self::assertSame($english, new Reading('x', ...$bounds, precision: $precision, isInterval: $isInterval, language: new English(), reference: $reference)->question());
    }

    private function read(string $text): Reading
    {
        return new DateReader()->read($text, Context::of());
    }
}
