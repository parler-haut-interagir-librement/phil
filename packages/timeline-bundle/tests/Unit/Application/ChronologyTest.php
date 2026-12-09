<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Application;

use Phil\TimelineBundle\Application\ChronicleView;
use Phil\TimelineBundle\Application\Chronology;
use Phil\TimelineBundle\Application\EraSection;
use Phil\TimelineBundle\Application\Item;
use Phil\TimelineBundle\Application\Lane;
use Phil\TimelineBundle\Application\PlaceEntries;
use Phil\TimelineBundle\Application\StoredEntries;
use Phil\TimelineBundle\Application\TimelineCatalog;
use Phil\TimelineBundle\Application\TimelineView;
use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\Exception\TimelineNotFound;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Domain\ValueObject\Era;
use Phil\TimelineBundle\Domain\ValueObject\Place;
use Phil\TimelineBundle\Domain\ValueObject\Thread;
use Phil\TimelineBundle\Domain\ValueObject\Timeline;
use Phil\TimelineBundle\Infrastructure\Memory\InMemoryEntryStore;
use Phil\TimelineBundle\Tests\Unit\Fixture\ArraySource;
use Phil\TimelineBundle\Tests\Unit\Fixture\CountingSources;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Chronology::class)]
#[CoversClass(TimelineView::class)]
#[CoversClass(ChronicleView::class)]
#[CoversClass(Item::class)]
#[CoversClass(EraSection::class)]
#[CoversClass(Lane::class)]
#[CoversClass(PlaceEntries::class)]
#[CoversClass(StoredEntries::class)]
final class ChronologyTest extends TestCase
{
    public function testEntriesOfEverySourceAreSortedByDate(): void
    {
        $view = $this->chronology(
            new Timeline('career', 'Career', ['a', 'b']),
            new ArraySource('a', [self::entry('a1', '2024'), self::entry('a2', '1820~')]),
            new ArraySource('b', [self::entry('b1', '..2024'), self::entry('b2', '182X')]),
        )->view('career');

        self::assertSame(['b:b2', 'a:a2', 'b:b1', 'a:a1'], self::keys($view->items));
        self::assertFalse($view->truncated);
        self::assertFalse($view->isEmpty());
        self::assertSame('career', $view->timeline->name);
    }

    public function testEntriesOfTheSameDateKeepTheOrderOfTheSourcesThenOfEachSource(): void
    {
        $view = $this->chronology(
            new Timeline('t', 'T', ['b', 'a']),
            new ArraySource('a', [self::entry('a1', '2024'), self::entry('a2', '2024')]),
            new ArraySource('b', [self::entry('b2', '2024'), self::entry('b1', '2024')]),
        )->view('t');

        self::assertSame(['b:b2', 'b:b1', 'a:a1', 'a:a2'], self::keys($view->items));
    }

    public function testASourceNotNamedByTheTimelineIsNotRead(): void
    {
        $other = new ArraySource('other', [self::entry('o', '2024')]);
        $view = $this->chronology(new Timeline('t', 'T', ['a']), new ArraySource('a', []), $other)->view('t');

        self::assertTrue($view->isEmpty());
        self::assertSame([], $other->asked);
    }

    public function testEachSourceIsAskedForOneEntryMoreThanShown(): void
    {
        $a = new ArraySource('a', []);
        $this->chronology(new Timeline('t', 'T', ['a'], maxEntries: 3), $a)->view('t');

        self::assertSame([['t', 4]], $a->asked);
    }

    public function testTheEarliestEntriesAreShownAndTheCutIsSaid(): void
    {
        $view = $this->chronology(
            new Timeline('t', 'T', ['a', 'b'], maxEntries: 2),
            new ArraySource('a', [self::entry('a3', '2003')]),
            new ArraySource('b', [self::entry('b1', '2001'), self::entry('b2', '2002')]),
        )->view('t');

        self::assertSame(['b:b1', 'b:b2'], self::keys($view->items));
        self::assertTrue($view->truncated);
    }

    public function testExactlyAsManyEntriesAsShownIsNotACut(): void
    {
        $view = $this->chronology(new Timeline('t', 'T', ['a'], maxEntries: 2), new ArraySource('a', [self::entry('a1', '2001'), self::entry('a2', '2002')]))->view('t');

        self::assertSame(['a:a1', 'a:a2'], self::keys($view->items));
        self::assertFalse($view->truncated);
    }

    public function testASourceThatGivesMoreThanAskedIsReadNoFurther(): void
    {
        $entries = array_map(static fn (int $year): Entry => self::entry('e'.$year, (string) $year), range(2010, 2001));
        $source = new ArraySource('a', $entries);
        $view = $this->chronology(new Timeline('t', 'T', ['a'], maxEntries: 2), $source)->view('t');

        self::assertSame(['a:e2008', 'a:e2009'], self::keys($view->items));
        self::assertTrue($view->truncated);
        self::assertSame(3, $source->given);
    }

    public function testAnIdentifierGivenTwiceBySourceKeepsTheFirst(): void
    {
        $view = $this->chronology(
            new Timeline('t', 'T', ['a', 'b']),
            new ArraySource('a', [self::entry('x', '2002', 'First'), self::entry('x', '2001', 'Second'), self::entry('y', '2004')]),
            new ArraySource('b', [self::entry('x', '2003')]),
        )->view('t');

        self::assertSame(['a:x', 'b:x', 'a:y'], self::keys($view->items));
        self::assertSame('First', $view->items[0]->entry->title);
    }

    public function testATimelineNotDeclaredIsNotFound(): void
    {
        $this->expectException(TimelineNotFound::class);

        $this->chronology(new Timeline('t', 'T', ['a']))->view('other');
    }

    public function testASourceNoServiceGivesIsSaid(): void
    {
        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains('The timeline "t" reads the source "b", which no service gives.');

        $this->chronology(new Timeline('t', 'T', ['a', 'b']), new ArraySource('a', []))->view('t');
    }

    public function testTwoSourcesOfTheSameNameAreRefused(): void
    {
        $this->expectException(InvalidTimeline::class);
        $this->expectExceptionMessageIsOrContains('Two sources are named "a".');

        $this->chronology(new Timeline('t', 'T', ['a']), new ArraySource('a', []), new ArraySource('a', []))->view('t');
    }

    public function testTheSourcesAreGatheredOnce(): void
    {
        $sources = new CountingSources([new ArraySource('a', [])]);
        $chronology = new Chronology(new TimelineCatalog([new Timeline('t', 'T', ['a'])]), $sources);

        $chronology->view('t');
        $chronology->view('t');

        self::assertSame(1, $sources->count);
    }

    public function testEntriesFallInTheFirstEraThatHoldsThem(): void
    {
        $timeline = new Timeline('t', 'T', ['a'], [new Thread('work', 'Work')], [
            new Era('late', 'Late', FuzzyDate::parse('2010')),
            new Era('early', 'Early', FuzzyDate::parse('2000'), FuzzyDate::parse('2015')),
            new Era('empty', 'Empty', FuzzyDate::parse('1900'), FuzzyDate::parse('1901')),
        ]);
        $view = $this->chronology($timeline, new ArraySource('a', [
            self::entry('before', '1990'),
            self::entry('early', '2005'),
            self::entry('both', '2012'),
            self::entry('late', '2020'),
        ]))->view('t');

        self::assertSame(['empty', 'early', 'late'], array_map(static fn (EraSection $section): string => $section->era->id, $view->eras));
        self::assertSame([[], ['a:early', 'a:both'], ['a:late']], array_map(static fn (EraSection $section): array => self::keys($section->items), $view->eras));
        self::assertSame(['a:before'], self::keys($view->loose));
    }

    public function testEntriesAreGatheredByThreadInTheOrderOfTheThreads(): void
    {
        $timeline = new Timeline('t', 'T', ['a'], [new Thread('work', 'Work'), new Thread('talks', 'Talks'), new Thread('idle', 'Idle')]);
        $view = $this->chronology($timeline, new ArraySource('a', [
            self::entry('t1', '2001', thread: 'talks'),
            self::entry('w1', '2002', thread: 'work'),
            self::entry('n1', '2003'),
            self::entry('u1', '2004', thread: 'unknown'),
            self::entry('t2', '2005', thread: 'talks'),
        ]))->view('t');

        self::assertSame(['work', 'talks', 'idle', null], array_map(static fn (Lane $lane): ?string => $lane->thread?->id, $view->lanes));
        self::assertSame([['a:w1'], ['a:t1', 'a:t2'], [], ['a:n1', 'a:u1']], array_map(static fn (Lane $lane): array => self::keys($lane->items), $view->lanes));
        self::assertSame('Talks', $view->items[0]->thread?->label);
        self::assertNull($view->items[3]->thread);
    }

    public function testNoLaneWithoutAThreadWhenEveryEntryHasOne(): void
    {
        $timeline = new Timeline('t', 'T', ['a'], [new Thread('work', 'Work')]);
        $view = $this->chronology($timeline, new ArraySource('a', [self::entry('w', '2001', thread: 'work')]))->view('t');

        self::assertCount(1, $view->lanes);
        self::assertSame('work', $view->lanes[0]->thread?->id);
    }

    public function testAnItemHasAnAnchorUniqueOnItsTimeline(): void
    {
        $item = new Item('career', 'entered', self::entry('e1', '2024'));

        self::assertSame('career-entered-e1', $item->anchor());
        self::assertNull($item->thread);
    }

    public function testTheChronicleGathersEntriesByPlaceInTheOrderOfTheirFirstEntry(): void
    {
        $quebec = new Place('quebec', 'Québec', 46.81, -71.21);
        $montreal = new Place('montreal', 'Montréal');
        $chronicle = $this->chronology(new Timeline('t', 'T', ['a']), new ArraySource('a', [
            self::entry('n0', '1999'),
            self::entry('q2', '2003', place: new Place('quebec', 'Quebec City')),
            self::entry('m1', '2002', place: $montreal),
            self::entry('q1', '2001', place: $quebec),
            self::entry('n1', '2004'),
        ]))->chronicle('t');

        self::assertSame(['quebec', 'montreal'], array_map(static fn (PlaceEntries $entries): string => $entries->place->id, $chronicle->places));
        self::assertSame('Québec', $chronicle->places[0]->place->label);
        self::assertSame([['a:q1', 'a:q2'], ['a:m1']], array_map(static fn (PlaceEntries $entries): array => self::keys($entries->items), $chronicle->places));
        self::assertSame(['a:n0', 'a:n1'], self::keys($chronicle->unplaced));
        self::assertSame(['a:m1'], self::keys($chronicle->at('montreal')->items ?? []));
        self::assertSame(['a:q1', 'a:q2'], self::keys($chronicle->at('quebec')->items ?? []));
        self::assertNull($chronicle->at('paris'));
        self::assertCount(5, $chronicle->timeline->items);
    }

    public function testTheEntriesWrittenByHandAreASource(): void
    {
        $store = new InMemoryEntryStore();
        $store->save('t', self::entry('e2', '2002'));
        $store->save('t', self::entry('e1', '2001'));
        $store->save('other', self::entry('o', '2000'));

        $source = new StoredEntries($store);

        self::assertSame('entered', $source->name());
        self::assertSame(['e1'], array_map(static fn (Entry $entry): string => $entry->id, [...$source->entries('t', 1)]));
        self::assertSame(['entered:e1', 'entered:e2'], self::keys($this->chronology(new Timeline('t', 'T', ['entered']), $source)->view('t')->items));
    }

    private function chronology(Timeline $timeline, ArraySource|StoredEntries ...$sources): Chronology
    {
        return new Chronology(new TimelineCatalog([$timeline]), $sources);
    }

    /**
     * @param list<Item> $items
     *
     * @return list<string>
     */
    private static function keys(array $items): array
    {
        return array_map(static fn (Item $item): string => $item->source.':'.$item->entry->id, $items);
    }

    private static function entry(string $id, string $date, string $title = 'An entry', ?string $thread = null, ?Place $place = null): Entry
    {
        return new Entry($id, $title, FuzzyDate::parse($date), thread: $thread, place: $place);
    }
}
