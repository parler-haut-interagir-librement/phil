<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Tests\Unit;

use Closure;
use Phil\NaturalDates\Exception\InvalidLanguage;
use Phil\NaturalDates\Season;
use Phil\NaturalDates\Unit;
use Phil\NaturalDates\Word;
use Phil\NaturalDates\WordKind;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Word::class)]
#[CoversClass(Season::class)]
final class WordTest extends TestCase
{
    /**
     * @return iterable<string, array{Word, WordKind, int, int}>
     */
    public static function words(): iterable
    {
        yield 'Monday' => [Word::weekday(1), WordKind::Weekday, 1, 0];
        yield 'Sunday' => [Word::weekday(7), WordKind::Weekday, 7, 0];
        yield 'January' => [Word::month(1), WordKind::Month, 1, 0];
        yield 'December' => [Word::month(12), WordKind::Month, 12, 0];
        yield 'zero' => [Word::number(0), WordKind::Number, 0, 0];
        yield 'the largest number' => [Word::number(999_999), WordKind::Number, 999_999, 0];
        yield 'the first' => [Word::ordinal(1), WordKind::Ordinal, 1, 0];
        yield 'the 31st' => [Word::ordinal(31), WordKind::Ordinal, 31, 0];
        yield 'a week ago' => [Word::dayOffset(-7), WordKind::DayOffset, -7, 0];
        yield 'in a week' => [Word::dayOffset(7), WordKind::DayOffset, 7, 0];
        yield 'the whole day' => [Word::partOfDay(0, 24), WordKind::PartOfDay, 0, 24];
        yield 'the last hour' => [Word::partOfDay(23, 24), WordKind::PartOfDay, 23, 24];
        yield 'the first hour' => [Word::partOfDay(0, 1), WordKind::PartOfDay, 0, 1];
        yield 'midnight' => [Word::time(0), WordKind::Time, 0, 0];
        yield 'one minute to midnight' => [Word::time(23, 59), WordKind::Time, 23 * 60 + 59, 0];
        yield 'an opener' => [Word::opener(), WordKind::Opener, 0, 0];
        yield 'an opener closed by "at"' => [Word::opener(closedByAt: true), WordKind::Opener, 1, 0];
        yield 'a date' => [Word::date(2026, 11, 12), WordKind::Date, 20_261_112, 0];
        yield 'now' => [Word::now(), WordKind::Now, 0, 0];
        yield 'next' => [Word::next(), WordKind::Next, 0, 0];
        yield 'last' => [Word::last(), WordKind::Last, 0, 0];
        yield 'this' => [Word::this(), WordKind::This, 0, 0];
        yield 'in' => [Word::in(), WordKind::In, 0, 0];
        yield 'ago' => [Word::ago(), WordKind::Ago, 0, 0];
        yield 'ago before' => [Word::agoBefore(), WordKind::AgoBefore, 0, 0];
        yield 'early' => [Word::early(), WordKind::Early, 0, 0];
        yield 'mid' => [Word::mid(), WordKind::Mid, 0, 0];
        yield 'late' => [Word::late(), WordKind::Late, 0, 0];
        yield 'week of' => [Word::weekOf(), WordKind::WeekOf, 0, 0];
        yield 'at' => [Word::at(), WordKind::At, 0, 0];
        yield 'a filler' => [Word::filler(), WordKind::Filler, 0, 0];
    }

    #[DataProvider('words')]
    public function testAWordKeepsWhatItMeans(Word $word, WordKind $kind, int $value, int $until): void
    {
        self::assertSame([$kind, $value, $until, null, null], [$word->kind, $word->value, $word->until, $word->unit, $word->season]);
    }

    public function testAUnitAndASeasonAreKept(): void
    {
        self::assertSame([WordKind::Unit, Unit::Week], [Word::unit(Unit::Week)->kind, Word::unit(Unit::Week)->unit]);
        self::assertSame([WordKind::Season, Season::Winter], [Word::season(Season::Winter)->kind, Word::season(Season::Winter)->season]);
    }

    public function testACloserSaysWhereItStandsAlone(): void
    {
        $alone = static fn (Word $word): array => [$word->isFillerAlone(), $word->separatesAlone()];

        self::assertSame([false, false], $alone(Word::closer()));
        self::assertSame([true, false], $alone(Word::closer(fillerAlone: true)));
        self::assertSame([false, true], $alone(Word::closer(separatesAlone: true)));
        self::assertSame([true, true], $alone(Word::closer(true, true)));
        self::assertSame([false, true], $alone(Word::dash()));
        self::assertSame([false, false], $alone(Word::opener(closedByAt: true)));
        self::assertSame([false, false], $alone(Word::number(3)));
    }

    /**
     * @return iterable<string, array{Closure(): Word, string}>
     */
    public static function outOfRange(): iterable
    {
        yield 'weekday 0' => [static fn (): Word => Word::weekday(0), 'A weekday is from 1 to 7, not 0.'];
        yield 'weekday 8' => [static fn (): Word => Word::weekday(8), 'A weekday is from 1 to 7, not 8.'];
        yield 'month 0' => [static fn (): Word => Word::month(0), 'A month is from 1 to 12, not 0.'];
        yield 'month 13' => [static fn (): Word => Word::month(13), 'A month is from 1 to 12, not 13.'];
        yield 'number -1' => [static fn (): Word => Word::number(-1), 'A number is from 0 to 999999, not -1.'];
        yield 'number 1000000' => [static fn (): Word => Word::number(1_000_000), 'A number is from 0 to 999999, not 1000000.'];
        yield 'ordinal 0' => [static fn (): Word => Word::ordinal(0), 'A ordinal is from 1 to 31, not 0.'];
        yield 'ordinal 32' => [static fn (): Word => Word::ordinal(32), 'A ordinal is from 1 to 31, not 32.'];
        yield 'day offset -8' => [static fn (): Word => Word::dayOffset(-8), 'A day offset is from -7 to 7, not -8.'];
        yield 'day offset 8' => [static fn (): Word => Word::dayOffset(8), 'A day offset is from -7 to 7, not 8.'];
        yield 'part from -1' => [static fn (): Word => Word::partOfDay(-1, 6), 'A part of the day is from 0 to 23, not -1.'];
        yield 'part from 24' => [static fn (): Word => Word::partOfDay(24, 24), 'A part of the day is from 0 to 23, not 24.'];
        yield 'part ending as it starts' => [static fn (): Word => Word::partOfDay(6, 6), 'A part of the day is from 7 to 24, not 6.'];
        yield 'part until 25' => [static fn (): Word => Word::partOfDay(6, 25), 'A part of the day is from 7 to 24, not 25.'];
        yield 'hour 24' => [static fn (): Word => Word::time(24), 'A hour is from 0 to 23, not 24.'];
        yield 'hour -1' => [static fn (): Word => Word::time(-1), 'A hour is from 0 to 23, not -1.'];
        yield 'minute 60' => [static fn (): Word => Word::time(0, 60), 'A minute is from 0 to 59, not 60.'];
        yield 'minute -1' => [static fn (): Word => Word::time(0, -1), 'A minute is from 0 to 59, not -1.'];
    }

    /**
     * @param Closure(): Word $word
     */
    #[DataProvider('outOfRange')]
    public function testAWordOutOfItsRangeIsAMistakeInTheLanguage(Closure $word, string $message): void
    {
        $this->expectExceptionObject(new InvalidLanguage($message));

        $word();
    }
}
