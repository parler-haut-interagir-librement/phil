<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\Enum\Unlock;
use Phil\SeriesBundle\Domain\Exception\InvalidSeries;
use Phil\SeriesBundle\Domain\Exception\SeriesNotFound;
use Phil\SeriesBundle\Domain\Exception\SeriesRuleBroken;
use Phil\SeriesBundle\Domain\Exception\TargetNotAllowed;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Series::class)]
#[CoversClass(Season::class)]
#[CoversClass(Entry::class)]
#[CoversClass(Reading::class)]
#[CoversClass(SeriesStart::class)]
#[CoversClass(SeriesNotFound::class)]
#[CoversClass(SeriesRuleBroken::class)]
#[CoversClass(TargetNotAllowed::class)]
final class ModelTest extends TestCase
{
    use AssertsThrown;

    private const string S = '01JKS00000000000000000000A';

    private const string P = '01JKP00000000000000000000A';

    private const string E = '01JKE00000000000000000000A';

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    public function testASeries(): void
    {
        $series = new Series(self::S, ' Course ', self::at('2026-12-03'));

        self::assertSame(self::S, $series->id());
        self::assertSame('Course', $series->title());
        self::assertSame(SeriesStatus::Ongoing, $series->changeStatus(SeriesStatus::Paused));
        self::assertSame(SeriesStatus::Paused, $series->changeStatus(SeriesStatus::Finished));
        self::assertSame(SeriesStatus::Finished, $series->status());
        self::assertThrown(InvalidSeries::class, 'series identifier', static fn (): Series => new Series('x', 'Course', self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'title', static fn (): Series => new Series(self::S, '', self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'title', static fn () => $series->retitle(' '));
        self::assertThrown(InvalidSeries::class, 'A cadence is an ISO 8601 duration', static fn () => $series->announce('P'));
    }

    public function testHowTheEntriesOfASeriesOpen(): void
    {
        $series = new Series(self::S, 'Course', self::at('2026-12-03'));

        self::assertThrown(InvalidSeries::class, 'Entries opened by drip need the interval between two of them.', static fn () => $series->unlockBy(Unlock::Drip));
        self::assertThrown(InvalidSeries::class, 'A drip interval lasts', static fn () => $series->unlockBy(Unlock::Drip, 'PT1M'));
        self::assertThrown(InvalidSeries::class, 'Only entries opened by drip take an interval.', static fn () => $series->unlockBy(Unlock::Sequential, 'P1D'));
        self::assertThrown(InvalidSeries::class, 'Only entries opened by drip', static fn () => $series->unlockBy(Unlock::Open, 'P1D'));
        self::assertSame(Unlock::Open, $series->unlock());
        self::assertNull($series->dripInterval());

        $series->unlockBy(Unlock::Drip, 'P1D');
        self::assertSame(Unlock::Drip, $series->unlock());
        self::assertSame('P1D', $series->dripInterval());

        $series->unlockBy(Unlock::Sequential);
        self::assertSame(Unlock::Sequential, $series->unlock());
        self::assertNull($series->dripInterval());
    }

    public function testASeason(): void
    {
        $season = new Season(self::P, self::S, 'Part 1', 1, self::at('2026-12-03'));
        $season->place(3);

        self::assertSame(3, $season->position());
        self::assertThrown(InvalidSeries::class, 'A place in a series counts from 1.', static fn () => $season->place(0));
        self::assertThrown(InvalidSeries::class, 'counts from 1', static fn (): Season => new Season(self::P, self::S, 'Part 1', 0, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'season identifier', static fn (): Season => new Season('x', self::S, 'Part 1', 1, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'series identifier', static fn (): Season => new Season(self::P, 'x', 'Part 1', 1, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'title', static fn (): Season => new Season(self::P, self::S, ' ', 1, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'title', static fn () => $season->retitle(''));
        self::assertSame(3, $season->position());
    }

    public function testAnEntry(): void
    {
        $entry = new Entry(self::E, self::S, new Target('lesson', '1'), ' Vectors ', 1, self::at('2026-12-03'));

        self::assertSame('Vectors', $entry->title());
        self::assertEquals(self::at('2026-12-03'), $entry->publishedAt());
        $entry->schedule(self::at('2026-12-10'));
        self::assertEquals(self::at('2026-12-10'), $entry->publishedAt());

        $entry->place(4, self::P);
        self::assertSame(4, $entry->position());
        self::assertSame(self::P, $entry->seasonId());
        $entry->place(1, null);
        self::assertNull($entry->seasonId());

        self::assertThrown(InvalidSeries::class, 'counts from 1', static fn () => $entry->place(0, null));
        self::assertThrown(InvalidSeries::class, 'season identifier', static fn () => $entry->place(2, 'x'));
        self::assertSame(1, $entry->position());
        self::assertThrown(InvalidSeries::class, 'counts from 1', static fn (): Entry => new Entry(self::E, self::S, new Target('lesson', '1'), 'L', 0, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'entry identifier', static fn (): Entry => new Entry('x', self::S, new Target('lesson', '1'), 'L', 1, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'series identifier', static fn (): Entry => new Entry(self::E, 'x', new Target('lesson', '1'), 'L', 1, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'title', static fn (): Entry => new Entry(self::E, self::S, new Target('lesson', '1'), '', 1, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'title', static fn () => $entry->retitle(''));
    }

    public function testAReadingAndAStart(): void
    {
        self::assertThrown(InvalidSeries::class, 'reading identifier', static fn (): Reading => new Reading('x', 'ana', new Target('lesson', '1'), self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'member', static fn (): Reading => new Reading(self::E, 'a@b', new Target('lesson', '1'), self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'start identifier', static fn (): SeriesStart => new SeriesStart('x', 'ana', self::S, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'member', static fn (): SeriesStart => new SeriesStart(self::E, '', self::S, self::at('2026-12-03')));
        self::assertThrown(InvalidSeries::class, 'series identifier', static fn (): SeriesStart => new SeriesStart(self::E, 'ana', 'x', self::at('2026-12-03')));
    }

    public function testTheMessagesCutWhatTheyRepeat(): void
    {
        self::assertSame('No series goes by "'.str_repeat('x', 40).'".', SeriesNotFound::series(str_repeat('x', 50))->getMessage());
        self::assertSame('No season of the series goes by "'.str_repeat('x', 40).'".', SeriesNotFound::season(str_repeat('x', 50))->getMessage());
        self::assertSame('No entry of the series goes by "'.str_repeat('x', 40).'".', SeriesNotFound::entry(str_repeat('x', 50))->getMessage());
        self::assertSame('The series holds no entry for "'.str_repeat('x', 80).'".', SeriesNotFound::target(str_repeat('x', 90))->getMessage());
        self::assertSame('No series goes by "?".', SeriesNotFound::series("\xFF")->getMessage());
        $long = 'a'.str_repeat('é', 90);
        self::assertSame('No entry of the series goes by "a'.str_repeat('é', 39).'".', SeriesNotFound::entry($long)->getMessage());
        self::assertSame('The series holds no entry for "a'.str_repeat('é', 79).'".', SeriesNotFound::target($long)->getMessage());
        self::assertSame('No series holds "a'.str_repeat('é', 79).'": a reading is kept only for a target of a series.', TargetNotAllowed::inNoSeries($long)->getMessage());
        self::assertSame('The series already holds "'.str_repeat('x', 80).'": a target appears once in a series.', TargetNotAllowed::alreadyInSeries(str_repeat('x', 90))->getMessage());
        self::assertSame('No series holds "'.str_repeat('x', 80).'": a reading is kept only for a target of a series.', TargetNotAllowed::inNoSeries(str_repeat('x', 90))->getMessage());
        self::assertSame('The targets of type "episode" are not put in series.', TargetNotAllowed::type('episode')->getMessage());
        self::assertSame('A series holds at most 7 entries.', SeriesRuleBroken::tooManyEntries(7)->getMessage());
        self::assertSame('A series holds at most 7 seasons.', SeriesRuleBroken::tooManySeasons(7)->getMessage());
        self::assertSame('Only an empty season is removed: move or remove its entries first.', SeriesRuleBroken::seasonNotEmpty()->getMessage());
    }
}
