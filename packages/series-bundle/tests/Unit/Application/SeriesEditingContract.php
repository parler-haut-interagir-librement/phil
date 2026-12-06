<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\SeriesBundle\Application\Neighbours;
use Phil\SeriesBundle\Application\TableOfContents;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Enum\SeriesStatus;
use Phil\SeriesBundle\Domain\Enum\Unlock;
use Phil\SeriesBundle\Domain\Event\EntryAdded;
use Phil\SeriesBundle\Domain\Event\SeriesStatusChanged;
use Phil\SeriesBundle\Domain\Exception\InvalidSeries;
use Phil\SeriesBundle\Domain\Exception\SeriesNotFound;
use Phil\SeriesBundle\Domain\Exception\SeriesRuleBroken;
use Phil\SeriesBundle\Domain\Exception\TargetNotAllowed;
use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Phil\SeriesBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\SeriesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\TestCase;

/**
 * The editing of series, seasons and entries, and what a reader sees of them, whatever store keeps them: each check
 * reads again from the store.
 */
abstract class SeriesEditingContract extends TestCase
{
    use AssertsThrown;

    private const string UNKNOWN = '01JKZ00000000000000000000Z';

    protected World $world;

    #[Override]
    protected function setUp(): void
    {
        $this->world = new World($this->store());
    }

    abstract protected function store(): SeriesRepositoryInterface;

    /** Forgets the objects loaded, so that the next reads come from the store. */
    abstract protected function refresh(): void;

    /**
     * The entries of the series by place, as "title" or "title (season)".
     *
     * @return list<string>
     */
    private function order(string $seriesId): array
    {
        $this->refresh();
        $contents = $this->world->navigation->tableOfContents($seriesId);
        $seasons = [];

        foreach ($contents->seasons as $season) {
            $seasons[$season->id()] = $season->title();
        }

        $order = [];

        foreach ($contents->entries as $index => $entry) {
            self::assertSame($index + 1, $entry->position());
            $order[] = null === $entry->seasonId() ? $entry->title() : \sprintf('%s (%s)', $entry->title(), $seasons[$entry->seasonId()]);
        }

        return $order;
    }

    /**
     * @return list<string>
     */
    private function seasonTitles(string $seriesId): array
    {
        $this->refresh();
        $titles = [];

        foreach ($this->world->seasons->seasons($seriesId) as $index => $season) {
            self::assertSame($index + 1, $season->position());
            $titles[] = $season->title();
        }

        return $titles;
    }

    public function testASeriesIsCreatedOngoingAndOpen(): void
    {
        $series = $this->world->catalog->create('  Linear algebra ');
        $this->refresh();
        $kept = $this->world->catalog->get($series->id());

        self::assertSame('Linear algebra', $kept->title());
        self::assertSame(SeriesStatus::Ongoing, $kept->status());
        self::assertNull($kept->cadence());
        self::assertSame(Unlock::Open, $kept->unlock());
        self::assertNull($kept->dripInterval());
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00:00 UTC'), $kept->createdAt());
    }

    public function testASeriesIsCreatedWithItsCadenceAndItsDrip(): void
    {
        $series = $this->world->catalog->create('Course', 'P1W', Unlock::Drip, 'P1D');
        $this->refresh();
        $kept = $this->world->catalog->get($series->id());

        self::assertSame('P1W', $kept->cadence());
        self::assertSame(Unlock::Drip, $kept->unlock());
        self::assertSame('P1D', $kept->dripInterval());
    }

    public function testASeriesRefusedIsNotKept(): void
    {
        self::assertThrown(InvalidSeries::class, 'need the interval', fn (): Series => $this->world->catalog->create('Course', null, Unlock::Drip));
        self::assertThrown(InvalidSeries::class, 'cadence', fn (): Series => $this->world->catalog->create('Course', 'P1X'));
    }

    public function testAnUnknownSeriesIsNotFound(): void
    {
        self::assertThrown(SeriesNotFound::class, 'No series goes by "'.self::UNKNOWN.'"', fn (): Series => $this->world->catalog->get(self::UNKNOWN));
        self::assertThrown(InvalidSeries::class, 'series identifier', fn (): Series => $this->world->catalog->get('nope'));
    }

    public function testASeriesIsRetitledAnnouncedAndOpenedOtherwise(): void
    {
        $id = $this->world->catalog->create('Course', 'P1W', Unlock::Drip, 'P1D')->id();

        self::assertSame('Algebra', $this->world->catalog->retitle($id, 'Algebra')->title());
        self::assertSame('P2W', $this->world->catalog->announce($id, 'P2W')->cadence());
        self::assertSame(Unlock::Sequential, $this->world->catalog->unlockBy($id, Unlock::Sequential)->unlock());
        $this->refresh();

        $kept = $this->world->catalog->get($id);
        self::assertSame('Algebra', $kept->title());
        self::assertSame('P2W', $kept->cadence());
        self::assertSame(Unlock::Sequential, $kept->unlock());
        self::assertNull($kept->dripInterval());

        self::assertNull($this->world->catalog->announce($id, null)->cadence());
        self::assertSame('PT12H', $this->world->catalog->unlockBy($id, Unlock::Drip, 'PT12H')->dripInterval());
        $this->refresh();
        self::assertNull($this->world->catalog->get($id)->cadence());
        self::assertSame('PT12H', $this->world->catalog->get($id)->dripInterval());
    }

    public function testAChangeOfStatusIsDispatchedOnce(): void
    {
        $id = $this->world->catalog->create('Course')->id();

        self::assertSame(SeriesStatus::Paused, $this->world->catalog->changeStatus($id, SeriesStatus::Paused)->status());
        self::assertEquals([new SeriesStatusChanged($id, 'ongoing', 'paused')], $this->world->events->take());
        $this->refresh();

        self::assertSame(SeriesStatus::Paused, $this->world->catalog->changeStatus($id, SeriesStatus::Paused)->status());
        self::assertSame([], $this->world->events->take());

        $this->world->catalog->changeStatus($id, SeriesStatus::Finished);
        self::assertEquals([new SeriesStatusChanged($id, 'paused', 'finished')], $this->world->events->take());
        $this->refresh();
        self::assertSame(SeriesStatus::Finished, $this->world->catalog->get($id)->status());
    }

    public function testASeriesIsRemovedWithItsSeasonsEntriesAndStarts(): void
    {
        [$id, $entries] = $this->world->series('Course', '1', '2');
        [$other] = $this->world->series('Other', '1');
        $season = $this->world->seasons->add($id, 'Part 1')->id();
        $this->world->reading->markRead('ana', World::lesson('1'));

        $this->world->catalog->remove($id);
        $this->refresh();

        self::assertThrown(SeriesNotFound::class, 'No series', fn (): Series => $this->world->catalog->get($id));
        self::assertThrown(SeriesNotFound::class, 'No season', fn (): Season => $this->world->seasons->get($season));
        self::assertThrown(SeriesNotFound::class, 'No entry', fn (): Entry => $this->world->entries->get($entries[0]));
        self::assertNull($this->store()->findStart('ana', $id));
        self::assertNotNull($this->store()->findStart('ana', $other));
        self::assertNotNull($this->store()->findReading('ana', World::lesson('1')));
        self::assertCount(1, $this->world->navigation->tableOfContents($other)->entries);
    }

    public function testEntriesAreAddedAtTheEnd(): void
    {
        $id = $this->world->catalog->create('Course')->id();
        $first = $this->world->entries->add($id, World::lesson('1'), ' Vectors ');
        $this->world->clock->modify('+1 hour');
        $second = $this->world->entries->add($id, World::lesson('2'), 'Matrices', null, new DateTimeImmutable('2026-12-10 UTC'));

        self::assertEquals([
            new EntryAdded($id, $first->id(), 'lesson', '1'),
            new EntryAdded($id, $second->id(), 'lesson', '2'),
        ], $this->world->events->take());
        self::assertSame(['Vectors', 'Matrices'], $this->order($id));

        $kept = $this->world->entries->get($second->id());
        self::assertSame($id, $kept->seriesId());
        self::assertSame('lesson:2', $kept->target()->key());
        self::assertNull($kept->seasonId());
        self::assertEquals(new DateTimeImmutable('2026-12-03 11:00 UTC'), $kept->createdAt());
        self::assertEquals(new DateTimeImmutable('2026-12-10 UTC'), $kept->opensAt());
        self::assertNull($this->world->entries->get($first->id())->opensAt());
    }

    public function testATargetAppearsOncePerSeriesAndInAsManySeriesAsWanted(): void
    {
        [$id] = $this->world->series('Course', '1');
        [$other] = $this->world->series('Other');

        self::assertThrown(TargetNotAllowed::class, 'already holds "lesson:1"', fn (): Entry => $this->world->entries->add($id, World::lesson('1'), 'Again'));
        self::assertSame([], $this->world->events->take());
        self::assertSame(1, $this->world->entries->add($other, World::lesson('1'), 'Same')->position());
        self::assertSame(['Lesson 1'], $this->order($id));
        self::assertSame([$id, $other], array_map(static fn (Entry $entry): string => $entry->seriesId(), $this->world->navigation->entriesOf(World::lesson('1'))));
    }

    public function testTheTargetTypesBoundTheEntries(): void
    {
        $world = new World($this->store(), ['lesson', 'article']);
        $id = $world->catalog->create('Course')->id();

        self::assertThrown(TargetNotAllowed::class, 'type "episode"', static fn (): Entry => $world->entries->add($id, new Target('episode', '1'), 'Pilot'));
        self::assertSame(1, $world->entries->add($id, new Target('lesson', '1'), 'Vectors')->position());
        self::assertSame(2, $world->entries->add($id, new Target('article', '1'), 'Notes')->position());
        self::assertThrown(InvalidSeries::class, 'target type', fn (): World => new World($this->store(), ['Bad']));
    }

    public function testAnEntryGoesToAnExistingSeriesAndSeason(): void
    {
        [$id] = $this->world->series('Course');
        [$other] = $this->world->series('Other');
        $foreign = $this->world->seasons->add($other, 'Elsewhere')->id();

        self::assertThrown(SeriesNotFound::class, 'No series', fn (): Entry => $this->world->entries->add(self::UNKNOWN, World::lesson('1'), 'L'));
        self::assertThrown(SeriesNotFound::class, 'No season of the series goes by "'.$foreign.'"', fn (): Entry => $this->world->entries->add($id, World::lesson('1'), 'L', $foreign));
        self::assertThrown(SeriesNotFound::class, 'No season', fn (): Entry => $this->world->entries->add($id, World::lesson('1'), 'L', self::UNKNOWN));
        self::assertThrown(InvalidSeries::class, 'title', fn (): Entry => $this->world->entries->add($id, World::lesson('1'), ' '));

        $this->world->seasons->add($id, 'Part 1');
        self::assertThrown(SeriesNotFound::class, 'No season', fn (): Entry => $this->world->entries->add($id, World::lesson('1'), 'L', $foreign));
        self::assertSame([], $this->order($id));
    }

    public function testTheFirstSeasonTakesTheEntriesAlreadyThere(): void
    {
        [$id] = $this->world->series('Course', '1', '2');

        $first = $this->world->seasons->add($id, ' Part 1 ');
        self::assertSame('Part 1', $first->title());
        self::assertSame(1, $first->position());
        self::assertSame($id, $first->seriesId());
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00 UTC'), $first->createdAt());
        self::assertSame(2, $this->world->seasons->add($id, 'Part 2')->position());

        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 2 (Part 1)'], $this->order($id));
        self::assertSame(['Part 1', 'Part 2'], $this->seasonTitles($id));
    }

    public function testAnEntryGoesToTheLastSeasonOrToTheOneNamed(): void
    {
        [$id] = $this->world->series('Course', '1');
        $one = $this->world->seasons->add($id, 'Part 1')->id();
        $two = $this->world->seasons->add($id, 'Part 2')->id();
        $three = $this->world->seasons->add($id, 'Part 3')->id();

        $this->world->entries->add($id, World::lesson('2'), 'Lesson 2');
        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 2 (Part 3)'], $this->order($id));

        $this->world->entries->add($id, World::lesson('3'), 'Lesson 3', $two);
        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 3 (Part 2)', 'Lesson 2 (Part 3)'], $this->order($id));

        $this->world->entries->add($id, World::lesson('4'), 'Lesson 4', $one);
        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 4 (Part 1)', 'Lesson 3 (Part 2)', 'Lesson 2 (Part 3)'], $this->order($id));

        $this->world->entries->add($id, World::lesson('5'), 'Lesson 5', $three);
        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 4 (Part 1)', 'Lesson 3 (Part 2)', 'Lesson 2 (Part 3)', 'Lesson 5 (Part 3)'], $this->order($id));
    }

    public function testAnEntryGoesWhereAnEmptySeasonBegins(): void
    {
        [$id] = $this->world->series('Course', '1');
        $this->world->seasons->add($id, 'Part 1');
        $two = $this->world->seasons->add($id, 'Part 2')->id();
        $this->world->seasons->add($id, 'Part 3');
        $this->world->entries->add($id, World::lesson('3'), 'Lesson 3');

        $this->world->entries->add($id, World::lesson('2'), 'Lesson 2', $two);

        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 2 (Part 2)', 'Lesson 3 (Part 3)'], $this->order($id));
    }

    public function testASeriesHoldsAHundredSeasonsAtMost(): void
    {
        [$id] = $this->world->series('Course');

        for ($i = 1; $i <= 100; ++$i) {
            $this->world->seasons->add($id, 'Part '.$i);
        }

        self::assertThrown(SeriesRuleBroken::class, 'at most 100 seasons', fn (): Season => $this->world->seasons->add($id, 'Part 101'));
        $this->refresh();
        self::assertCount(100, $this->world->seasons->seasons($id));
        self::assertThrown(SeriesNotFound::class, 'No series', fn (): Season => $this->world->seasons->add(self::UNKNOWN, 'Part'));
        self::assertThrown(SeriesNotFound::class, 'No series', fn (): array => $this->world->seasons->seasons(self::UNKNOWN));
        self::assertThrown(InvalidSeries::class, 'title', fn (): Season => $this->world->seasons->add($id, ''));
    }

    public function testASeasonIsRetitledAndFound(): void
    {
        [$id] = $this->world->series('Course');
        $season = $this->world->seasons->add($id, 'Part 1')->id();

        self::assertSame('Basics', $this->world->seasons->retitle($season, 'Basics')->title());
        $this->refresh();
        self::assertSame('Basics', $this->world->seasons->get($season)->title());
        self::assertThrown(SeriesNotFound::class, 'No season of the series goes by "'.self::UNKNOWN.'"', fn (): Season => $this->world->seasons->get(self::UNKNOWN));
    }

    public function testASeasonMovesWithItsEntries(): void
    {
        [$id] = $this->world->series('Course', '1', '2');
        $one = $this->world->seasons->add($id, 'Part 1')->id();
        $two = $this->world->seasons->add($id, 'Part 2')->id();
        $three = $this->world->seasons->add($id, 'Part 3')->id();
        $this->world->entries->add($id, World::lesson('3'), 'Lesson 3', $two);
        $this->world->entries->add($id, World::lesson('4'), 'Lesson 4', $three);

        $this->world->seasons->moveBefore($three, $one);
        self::assertSame(['Part 3', 'Part 1', 'Part 2'], $this->seasonTitles($id));
        self::assertSame(['Lesson 4 (Part 3)', 'Lesson 1 (Part 1)', 'Lesson 2 (Part 1)', 'Lesson 3 (Part 2)'], $this->order($id));

        $this->world->seasons->moveAfter($three, $two);
        self::assertSame(['Part 1', 'Part 2', 'Part 3'], $this->seasonTitles($id));
        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 2 (Part 1)', 'Lesson 3 (Part 2)', 'Lesson 4 (Part 3)'], $this->order($id));

        $this->world->seasons->moveAfter($one, $two);
        self::assertSame(['Part 2', 'Part 1', 'Part 3'], $this->seasonTitles($id));
        self::assertSame(['Lesson 3 (Part 2)', 'Lesson 1 (Part 1)', 'Lesson 2 (Part 1)', 'Lesson 4 (Part 3)'], $this->order($id));

        self::assertSame($one, $this->world->seasons->moveBefore($one, $one)->id());
        self::assertSame(['Part 2', 'Part 1', 'Part 3'], $this->seasonTitles($id));
    }

    public function testASeasonMovesOnlyAmongTheSeasonsOfItsSeries(): void
    {
        [$id] = $this->world->series('Course');
        [$other] = $this->world->series('Other');
        $one = $this->world->seasons->add($id, 'Part 1')->id();
        $foreign = $this->world->seasons->add($other, 'Elsewhere')->id();

        self::assertThrown(SeriesNotFound::class, 'goes by "'.$foreign.'"', fn (): Season => $this->world->seasons->moveAfter($one, $foreign));
        self::assertThrown(SeriesNotFound::class, 'No season', fn (): Season => $this->world->seasons->moveAfter(self::UNKNOWN, $one));
        self::assertSame(['Elsewhere'], $this->seasonTitles($other));
    }

    public function testOnlyAnEmptySeasonIsRemoved(): void
    {
        [$id] = $this->world->series('Course', '1');
        $one = $this->world->seasons->add($id, 'Part 1')->id();
        $two = $this->world->seasons->add($id, 'Part 2')->id();
        $this->world->seasons->add($id, 'Part 3');

        self::assertThrown(SeriesRuleBroken::class, 'Only an empty season', fn () => $this->world->seasons->remove($one));
        self::assertSame(['Part 1', 'Part 2', 'Part 3'], $this->seasonTitles($id));

        $this->world->seasons->remove($two);
        self::assertSame(['Part 1', 'Part 3'], $this->seasonTitles($id));
        self::assertSame(['Lesson 1 (Part 1)'], $this->order($id));
        self::assertThrown(SeriesNotFound::class, 'No season', fn () => $this->world->seasons->remove($two));
    }

    public function testAnEntryIsFoundRetitledAndScheduled(): void
    {
        [$id, [$entry]] = $this->world->series('Course', '1');

        self::assertSame($entry, $this->world->entries->find($id, World::lesson('1'))->id());
        self::assertThrown(SeriesNotFound::class, 'no entry for "lesson:2"', fn (): Entry => $this->world->entries->find($id, World::lesson('2')));
        self::assertThrown(SeriesNotFound::class, 'No entry of the series goes by "'.self::UNKNOWN.'"', fn (): Entry => $this->world->entries->get(self::UNKNOWN));

        self::assertSame('Vectors', $this->world->entries->retitle($entry, 'Vectors')->title());
        $at = new DateTimeImmutable('2026-12-24 UTC');
        self::assertEquals($at, $this->world->entries->schedule($entry, $at)->opensAt());
        $this->refresh();

        $kept = $this->world->entries->get($entry);
        self::assertSame('Vectors', $kept->title());
        self::assertEquals($at, $kept->opensAt());

        $this->world->entries->schedule($entry, null);
        $this->refresh();
        self::assertNull($this->world->entries->get($entry)->opensAt());
    }

    public function testAnEntryMovesBeforeOrAfterAnother(): void
    {
        [$id, [$one, $two, $three, $four]] = $this->world->series('Course', '1', '2', '3', '4');

        $this->world->entries->moveBefore($four, $two);
        self::assertSame(['Lesson 1', 'Lesson 4', 'Lesson 2', 'Lesson 3'], $this->order($id));

        $this->world->entries->moveAfter($one, $three);
        self::assertSame(['Lesson 4', 'Lesson 2', 'Lesson 3', 'Lesson 1'], $this->order($id));

        $this->world->entries->moveBefore($one, $four);
        self::assertSame(['Lesson 1', 'Lesson 4', 'Lesson 2', 'Lesson 3'], $this->order($id));

        self::assertSame(2, $this->world->entries->moveAfter($four, $four)->position());
        self::assertSame(['Lesson 1', 'Lesson 4', 'Lesson 2', 'Lesson 3'], $this->order($id));
    }

    public function testAnEntryMovedTakesTheSeasonOfItsAnchor(): void
    {
        [$id, [$one, $two, $three]] = $this->world->series('Course', '1', '2', '3');
        $this->world->seasons->add($id, 'Part 1');
        $part2 = $this->world->seasons->add($id, 'Part 2')->id();
        $four = $this->world->entries->add($id, World::lesson('4'), 'Lesson 4', $part2)->id();

        $this->world->entries->moveAfter($four, $one);
        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 4 (Part 1)', 'Lesson 2 (Part 1)', 'Lesson 3 (Part 1)'], $this->order($id));

        $this->world->entries->moveBefore($two, $four);
        $this->world->entries->moveToSeason($three, $part2);
        $this->world->entries->moveToSeason($one, $part2);
        self::assertSame(['Lesson 2 (Part 1)', 'Lesson 4 (Part 1)', 'Lesson 3 (Part 2)', 'Lesson 1 (Part 2)'], $this->order($id));

        $this->world->entries->moveBefore($one, $three);
        $this->world->entries->moveAfter($two, $three);
        self::assertSame(['Lesson 4 (Part 1)', 'Lesson 1 (Part 2)', 'Lesson 3 (Part 2)', 'Lesson 2 (Part 2)'], $this->order($id));
    }

    public function testAnEntryMovesToTheEndOfASeason(): void
    {
        [$id, [$one]] = $this->world->series('Course', '1', '2', '3');
        $part1 = $this->world->seasons->add($id, 'Part 1')->id();
        $part2 = $this->world->seasons->add($id, 'Part 2')->id();
        $this->world->seasons->add($id, 'Part 3');
        $four = $this->world->entries->add($id, World::lesson('4'), 'Lesson 4')->id();

        $this->world->entries->moveToSeason($one, $part1);
        self::assertSame(['Lesson 2 (Part 1)', 'Lesson 3 (Part 1)', 'Lesson 1 (Part 1)', 'Lesson 4 (Part 3)'], $this->order($id));

        $this->world->entries->moveToSeason($four, $part2);
        self::assertSame(['Lesson 2 (Part 1)', 'Lesson 3 (Part 1)', 'Lesson 1 (Part 1)', 'Lesson 4 (Part 2)'], $this->order($id));
    }

    public function testAnEntryMovesOnlyWithinItsSeries(): void
    {
        [$id, [$one, $two]] = $this->world->series('Course', '1', '2');
        [$other, [$foreign]] = $this->world->series('Other', '9');
        $foreignSeason = $this->world->seasons->add($other, 'Elsewhere')->id();
        $this->world->seasons->add($id, 'Part 1');

        self::assertThrown(SeriesNotFound::class, 'No entry of the series goes by "'.$foreign.'"', fn (): Entry => $this->world->entries->moveBefore($one, $foreign));
        self::assertThrown(SeriesNotFound::class, 'No season', fn (): Entry => $this->world->entries->moveToSeason($one, $foreignSeason));
        self::assertThrown(SeriesNotFound::class, 'No entry', fn (): Entry => $this->world->entries->moveAfter(self::UNKNOWN, $two));
        self::assertSame(['Lesson 1 (Part 1)', 'Lesson 2 (Part 1)'], $this->order($id));
    }

    public function testAnEntryIsRemovedAndTheOthersMoveUp(): void
    {
        [$id, [, $two]] = $this->world->series('Course', '1', '2', '3');

        $this->world->entries->remove($two);

        self::assertSame(['Lesson 1', 'Lesson 3'], $this->order($id));
        self::assertThrown(SeriesNotFound::class, 'No entry', fn () => $this->world->entries->remove($two));
    }

    public function testTheTableOfContentsNumbersTheEntriesInTheirSeason(): void
    {
        [$id, [$one, $two]] = $this->world->series('Course', '1', '2');
        $this->world->seasons->add($id, 'Part 1');
        $part2 = $this->world->seasons->add($id, 'Part 2')->id();
        $three = $this->world->entries->add($id, World::lesson('3'), 'Lesson 3')->id();
        $this->refresh();

        $contents = $this->world->navigation->tableOfContents($id);
        self::assertSame('Course', $contents->series->title());
        self::assertSame(['Part 1', 'Part 2'], array_map(static fn (Season $season): string => $season->title(), $contents->seasons));
        self::assertSame([$three], array_map(static fn (Entry $entry): string => $entry->id(), $contents->entriesOf($contents->seasons[1])));
        self::assertSame([$one, $two], array_map(static fn (Entry $entry): string => $entry->id(), $contents->entriesOf($contents->seasons[0])));
        self::assertSame([1, 2, 1], array_map($contents->numberInSeason(...), $contents->entries));
        self::assertSame($part2, $contents->entries[2]->seasonId());

        [$other] = $this->world->series('Other', '9');
        self::assertSame(0, $contents->numberInSeason($this->world->navigation->tableOfContents($other)->entries[0]));
        self::assertThrown(SeriesNotFound::class, 'No series', fn (): TableOfContents => $this->world->navigation->tableOfContents(self::UNKNOWN));
    }

    public function testPreviousAndNext(): void
    {
        [$id, [$one, $two, $three]] = $this->world->series('Course', '1', '2', '3');
        $this->refresh();

        $first = $this->world->navigation->neighbours($id, World::lesson('1'));
        self::assertNull($first->previous);
        self::assertSame($one, $first->current->id());
        self::assertSame($two, $first->next?->id());
        self::assertSame(3, $first->total);

        $middle = $this->world->navigation->neighbours($id, World::lesson('2'));
        self::assertSame($one, $middle->previous?->id());
        self::assertSame($three, $middle->next?->id());

        $last = $this->world->navigation->neighbours($id, World::lesson('3'));
        self::assertSame($two, $last->previous?->id());
        self::assertNull($last->next);

        self::assertThrown(SeriesNotFound::class, 'no entry for "lesson:4"', fn (): Neighbours => $this->world->navigation->neighbours($id, World::lesson('4')));
        self::assertThrown(SeriesNotFound::class, 'No series', fn (): Neighbours => $this->world->navigation->neighbours(self::UNKNOWN, World::lesson('1')));
    }

    public function testTheNextEntryIsExpectedOneCadenceAfterTheLatestOut(): void
    {
        [$id, [$one, $two, $three]] = $this->world->series('Course', '1', '2', '3');

        self::assertNull($this->world->navigation->nextExpected($id));

        $this->world->catalog->announce($id, 'P1W');
        $this->world->entries->schedule($one, new DateTimeImmutable('2026-12-01 09:00 UTC'));
        $this->world->entries->schedule($two, new DateTimeImmutable('2026-11-20 09:00 UTC'));
        $this->world->entries->schedule($three, new DateTimeImmutable('2026-12-04 09:00 UTC'));
        $this->refresh();
        self::assertEquals(new DateTimeImmutable('2026-12-08 09:00 UTC'), $this->world->navigation->nextExpected($id));

        $this->world->entries->schedule($three, new DateTimeImmutable('2026-12-03 10:00 UTC'));
        self::assertEquals(new DateTimeImmutable('2026-12-10 10:00 UTC'), $this->world->navigation->nextExpected($id));

        $this->world->entries->schedule($three, null);
        self::assertEquals(new DateTimeImmutable('2026-12-10 10:00 UTC'), $this->world->navigation->nextExpected($id));

        $this->world->catalog->changeStatus($id, SeriesStatus::Paused);
        self::assertNull($this->world->navigation->nextExpected($id));
        $this->world->catalog->changeStatus($id, SeriesStatus::Finished);
        self::assertNull($this->world->navigation->nextExpected($id));
        self::assertThrown(SeriesNotFound::class, 'No series', fn (): ?DateTimeImmutable => $this->world->navigation->nextExpected(self::UNKNOWN));
    }

    public function testNoEntryExpectedBeforeTheFirstIsOut(): void
    {
        [$id, [$one]] = $this->world->series('Course', '1');
        $this->world->catalog->announce($id, 'P1D');
        [$empty] = $this->world->series('Empty');
        $this->world->catalog->announce($empty, 'P1D');

        $this->world->entries->schedule($one, new DateTimeImmutable('2026-12-03 10:00:01 UTC'));

        self::assertNull($this->world->navigation->nextExpected($id));
        self::assertNull($this->world->navigation->nextExpected($empty));
    }
}
