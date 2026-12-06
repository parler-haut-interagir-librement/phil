<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use PHPUnit\Framework\TestCase;

/**
 * What every repository does, whatever keeps the rows.
 */
abstract class RepositoryContract extends TestCase
{
    protected const string S1 = '01JKS00000000000000000000A';

    protected const string S2 = '01JKS00000000000000000000B';

    protected const string P1 = '01JKP00000000000000000000A';

    protected const string P2 = '01JKP00000000000000000000B';

    protected const string P3 = '01JKP00000000000000000000C';

    protected const string E1 = '01JKE00000000000000000000A';

    protected const string E2 = '01JKE00000000000000000000B';

    protected const string E3 = '01JKE00000000000000000000C';

    protected const string R1 = '01JKR00000000000000000000A';

    protected const string R2 = '01JKR00000000000000000000B';

    protected const string R3 = '01JKR00000000000000000000C';

    protected const string T1 = '01JKT00000000000000000000A';

    protected const string T2 = '01JKT00000000000000000000B';

    abstract protected function store(): SeriesRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    protected static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time.' UTC');
    }

    protected function series(string $id): Series
    {
        $series = new Series($id, 'Series '.$id, self::at('2026-12-03 10:00'));
        $this->store()->saveSeries($series);

        return $series;
    }

    protected function season(string $id, string $seriesId, int $position): Season
    {
        $season = new Season($id, $seriesId, 'Season '.$position, $position, self::at('2026-12-03 10:00'));
        $this->store()->saveSeason($season);

        return $season;
    }

    protected function entry(string $id, string $seriesId, string $target, int $position): Entry
    {
        $entry = new Entry($id, $seriesId, new Target('lesson', $target), 'Lesson '.$target, $position, self::at('2026-12-03 10:00'));
        $this->store()->saveEntry($entry);

        return $entry;
    }

    protected function reading(string $id, string $member, string $target, string $at = '2026-12-03 10:00'): Reading
    {
        $reading = new Reading($id, $member, new Target('lesson', $target), self::at($at));
        $this->store()->saveReading($reading);

        return $reading;
    }

    protected function start(string $id, string $member, string $seriesId, string $at = '2026-12-03 10:00'): SeriesStart
    {
        $start = new SeriesStart($id, $member, $seriesId, self::at($at));
        $this->store()->saveStart($start);

        return $start;
    }

    /**
     * @param list<Entry|Season|Reading|SeriesStart> $objects
     *
     * @return list<string>
     */
    protected static function ids(array $objects): array
    {
        return array_map(static fn (Entry|Season|Reading|SeriesStart $object): string => $object->id(), $objects);
    }

    public function testASeriesIsSavedAndFound(): void
    {
        $series = $this->series(self::S1);
        $series->retitle('Renamed');
        $this->store()->saveSeries($series);
        $this->refresh();

        self::assertSame('Renamed', $this->store()->findSeries(self::S1)?->title());
        self::assertNull($this->store()->findSeries(self::S2));
    }

    public function testTheSeasonsOfASeriesByPlace(): void
    {
        $this->season(self::P2, self::S1, 1);
        $this->season(self::P1, self::S1, 2);
        $this->season(self::P3, self::S2, 1);
        $this->refresh();

        self::assertSame([self::P2, self::P1], self::ids($this->store()->seasons(self::S1)));
        self::assertSame(2, $this->store()->countSeasons(self::S1));
        self::assertSame(0, $this->store()->countSeasons('01JKS00000000000000000000C'));
        self::assertSame('Season 2', $this->store()->findSeason(self::P1)?->title());

        $season = $this->store()->findSeason(self::P2);
        self::assertNotNull($season);
        $this->store()->removeSeason($season);
        $this->refresh();
        self::assertNull($this->store()->findSeason(self::P2));
        self::assertSame([self::P1], self::ids($this->store()->seasons(self::S1)));
    }

    public function testSeasonsInTheSamePlaceGoByIdentifier(): void
    {
        $this->season(self::P2, self::S1, 1);
        $this->season(self::P1, self::S1, 1);
        $this->refresh();

        self::assertSame([self::P1, self::P2], self::ids($this->store()->seasons(self::S1)));
    }

    public function testTheEntriesOfASeriesByPlace(): void
    {
        $this->entry(self::E3, self::S1, '3', 1);
        $this->entry(self::E1, self::S1, '1', 3);
        $this->entry(self::E2, self::S1, '2', 2);
        $this->entry('01JKE00000000000000000000D', self::S2, '1', 1);
        $this->refresh();

        self::assertSame([self::E3, self::E2, self::E1], self::ids($this->store()->entries(self::S1)));
        self::assertSame(3, $this->store()->countEntries(self::S1));
        self::assertSame(self::E2, $this->store()->findEntry(self::E2)?->id());
        self::assertNull($this->store()->findEntry('01JKE00000000000000000000Z'));
        self::assertSame(self::E1, $this->store()->findEntryByTarget(self::S1, new Target('lesson', '1'))?->id());
        self::assertNull($this->store()->findEntryByTarget(self::S1, new Target('lesson', '4')));
        self::assertNull($this->store()->findEntryByTarget(self::S1, new Target('article', '1')));
        self::assertNull($this->store()->findEntryByTarget(self::S2, new Target('lesson', '2')));

        $entry = $this->store()->findEntry(self::E2);
        self::assertNotNull($entry);
        $this->store()->removeEntry($entry);
        $this->refresh();
        self::assertSame([self::E3, self::E1], self::ids($this->store()->entries(self::S1)));
    }

    public function testEntriesInTheSamePlaceGoByIdentifier(): void
    {
        $this->entry(self::E2, self::S1, '2', 1);
        $this->entry(self::E1, self::S1, '1', 1);
        $this->refresh();

        self::assertSame([self::E1, self::E2], self::ids($this->store()->entries(self::S1)));
    }

    public function testTheEntriesOfATargetBySeries(): void
    {
        $this->entry('01JKE00000000000000000000E', '01JKS00000000000000000000D', '1', 2);
        $this->entry(self::E1, self::S2, '1', 1);
        $this->entry(self::E2, self::S1, '1', 4);
        $this->entry(self::E3, self::S1, '2', 1);
        $this->entry('01JKE00000000000000000000D', '01JKS00000000000000000000C', '1', 1);
        $this->refresh();

        self::assertSame([self::E2, self::E1, '01JKE00000000000000000000D', '01JKE00000000000000000000E'], self::ids($this->store()->entriesOf(new Target('lesson', '1'))));
        self::assertSame([], $this->store()->entriesOf(new Target('article', '1')));
    }

    public function testAnEntryIsSavedWithItsChanges(): void
    {
        $entry = $this->entry(self::E1, self::S1, '1', 1);
        $entry->place(2, self::P1);
        $entry->schedule(self::at('2026-12-24'));
        $this->store()->saveEntry($entry);
        $this->refresh();

        $kept = $this->store()->findEntry(self::E1);
        self::assertSame(2, $kept?->position());
        self::assertSame(self::P1, $kept->seasonId());
        self::assertEquals(self::at('2026-12-24'), $kept->opensAt());
    }

    public function testStartsAndReadings(): void
    {
        $this->start(self::T1, 'ana', self::S1);
        $this->reading(self::R1, 'ana', '1');
        $this->refresh();

        self::assertSame(self::T1, $this->store()->findStart('ana', self::S1)?->id());
        self::assertNull($this->store()->findStart('ana', self::S2));
        self::assertNull($this->store()->findStart('bob', self::S1));
        self::assertSame(self::R1, $this->store()->findReading('ana', new Target('lesson', '1'))?->id());
        self::assertNull($this->store()->findReading('ana', new Target('lesson', '2')));
        self::assertNull($this->store()->findReading('ana', new Target('article', '1')));
        self::assertNull($this->store()->findReading('bob', new Target('lesson', '1')));
    }

    public function testTheReadingsOfAMemberInASeries(): void
    {
        $this->entry(self::E1, self::S1, '2', 1);
        $this->entry(self::E2, self::S1, '10', 2);
        $this->entry(self::E3, self::S2, '3', 1);
        $this->reading(self::R1, 'ana', '2');
        $this->reading(self::R2, 'ana', '10');
        $this->reading(self::R3, 'ana', '3');
        $this->reading('01JKR00000000000000000000D', 'bob', '2');
        $this->store()->saveReading(new Reading('01JKR00000000000000000000E', 'ana', new Target('article', '2'), self::at('2026-12-03')));
        $this->refresh();

        self::assertSame([self::R2, self::R1], self::ids($this->store()->readingsIn('ana', self::S1)));
        self::assertSame([self::R3], self::ids($this->store()->readingsIn('ana', self::S2)));
        self::assertSame([], $this->store()->readingsIn('carl', self::S1));
    }

    public function testWhatAMemberLeftOldestFirst(): void
    {
        $this->start('01JKT00000000000000000000C', 'ana', '01JKS00000000000000000000C', '2026-12-02');
        $this->start(self::T1, 'ana', self::S2, '2026-12-02');
        $this->start(self::T2, 'ana', self::S1, '2026-12-01');
        $this->start('01JKT00000000000000000000D', 'bob', self::S1);
        $this->reading(self::R3, 'ana', '1', '2026-12-01');
        $this->reading(self::R2, 'ana', '2', '2026-12-02');
        $this->reading(self::R1, 'ana', '3', '2026-12-02');
        $this->reading('01JKR00000000000000000000D', 'bob', '1');
        $this->refresh();

        self::assertSame([self::T2, self::T1, '01JKT00000000000000000000C'], self::ids($this->store()->startsOf('ana')));
        self::assertSame([self::R3, self::R1, self::R2], self::ids($this->store()->readingsOf('ana')));
    }

    public function testAMemberIsForgotten(): void
    {
        $this->start(self::T1, 'ana', self::S1);
        $this->start(self::T2, 'bob', self::S1);
        $this->reading(self::R1, 'ana', '1');
        $this->reading(self::R2, 'ana', '2');
        $this->reading(self::R3, 'bob', '1');

        self::assertSame(3, $this->store()->forget('ana'));
        $this->refresh();

        self::assertSame([], $this->store()->startsOf('ana'));
        self::assertSame([], $this->store()->readingsOf('ana'));
        self::assertSame([self::T2], self::ids($this->store()->startsOf('bob')));
        self::assertSame([self::R3], self::ids($this->store()->readingsOf('bob')));
        self::assertSame(0, $this->store()->forget('ana'));
    }

    public function testASeriesIsRemovedWithWhatBelongsToIt(): void
    {
        $series = $this->series(self::S1);
        $this->series(self::S2);
        $this->season(self::P1, self::S1, 1);
        $this->season(self::P2, self::S2, 1);
        $this->entry(self::E1, self::S1, '1', 1);
        $this->entry(self::E2, self::S2, '1', 1);
        $this->start(self::T1, 'ana', self::S1);
        $this->start(self::T2, 'ana', self::S2);
        $this->reading(self::R1, 'ana', '1');

        $this->store()->removeSeries($series);
        $this->refresh();

        self::assertNull($this->store()->findSeries(self::S1));
        self::assertSame([], $this->store()->seasons(self::S1));
        self::assertSame([], $this->store()->entries(self::S1));
        self::assertNull($this->store()->findStart('ana', self::S1));
        self::assertNotNull($this->store()->findSeries(self::S2));
        self::assertSame([self::P2], self::ids($this->store()->seasons(self::S2)));
        self::assertSame([self::E2], self::ids($this->store()->entries(self::S2)));
        self::assertNotNull($this->store()->findStart('ana', self::S2));
        self::assertNotNull($this->store()->findReading('ana', new Target('lesson', '1')));
    }

    public function testATransactionAnswersWhatItsWorkAnswers(): void
    {
        self::assertSame(42, $this->store()->transactional(static fn (): int => 42));
    }
}
