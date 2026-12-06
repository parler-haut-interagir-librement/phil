<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\SeriesBundle\Application\EntryProgress;
use Phil\SeriesBundle\Application\ReadingProgress;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\Enum\Unlock;
use Phil\SeriesBundle\Domain\Event\SeriesFinished;
use Phil\SeriesBundle\Domain\Exception\InvalidSeries;
use Phil\SeriesBundle\Domain\Exception\SeriesNotFound;
use Phil\SeriesBundle\Domain\Exception\TargetNotAllowed;
use Phil\SeriesBundle\Domain\Model\Reading;
use Phil\SeriesBundle\Domain\Model\SeriesStart;
use Phil\SeriesBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\SeriesBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\TestCase;

/**
 * A member's starts, readings and progress, and their export and erasure, whatever store keeps them: each check reads
 * again from the store.
 */
abstract class ReadingContract extends TestCase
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
     * The state of each entry, as "state" or "state@date".
     *
     * @return list<string>
     */
    private function states(string $member, string $seriesId): array
    {
        $this->refresh();

        return array_map(
            static fn (EntryProgress $progress): string => $progress->state->value.($progress->opensAt instanceof DateTimeImmutable ? '@'.$progress->opensAt->format('m-d H:i') : ''),
            $this->world->reading->progress($member, $seriesId)->entries,
        );
    }

    public function testAReadingIsKeptOnceAndOnlyForATargetOfASeries(): void
    {
        $this->world->series('Course', '1');

        self::assertThrown(TargetNotAllowed::class, 'No series holds "lesson:2"', fn (): Reading => $this->world->reading->markRead('ana', World::lesson('2')));
        self::assertNull($this->store()->findReading('ana', World::lesson('2')));
        self::assertThrown(InvalidSeries::class, 'never an email address', fn (): Reading => $this->world->reading->markRead('ana@example.org', World::lesson('1')));

        $reading = $this->world->reading->markRead('ana', World::lesson('1'));
        self::assertSame('ana', $reading->member());
        self::assertSame('lesson:1', $reading->target()->key());
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00 UTC'), $reading->readAt());

        $this->world->clock->modify('+1 day');
        $this->refresh();
        $again = $this->world->reading->markRead('ana', World::lesson('1'));
        self::assertSame($reading->id(), $again->id());
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00 UTC'), $again->readAt());
    }

    public function testReadingStartsEverySeriesThatHoldsTheTarget(): void
    {
        [$course] = $this->world->series('Course', '1', '2');
        [$other] = $this->world->series('Other', '1', '3');
        [$third] = $this->world->series('Third', '9');
        $this->world->clock->modify('+1 hour');
        $this->world->reading->start('ana', $other);
        $this->world->clock->modify('+1 hour');

        $this->world->reading->markRead('ana', World::lesson('1'));
        $this->refresh();

        self::assertEquals(new DateTimeImmutable('2026-12-03 12:00 UTC'), $this->store()->findStart('ana', $course)?->startedAt());
        self::assertEquals(new DateTimeImmutable('2026-12-03 11:00 UTC'), $this->store()->findStart('ana', $other)?->startedAt());
        self::assertNull($this->store()->findStart('ana', $third));
        self::assertNull($this->store()->findStart('bob', $course));
    }

    public function testAStartIsKeptOnce(): void
    {
        [$id] = $this->world->series('Course', '1');

        $start = $this->world->reading->start('ana', $id);
        self::assertSame('ana', $start->member());
        self::assertSame($id, $start->seriesId());
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00 UTC'), $start->startedAt());

        $this->world->clock->modify('+1 day');
        $this->refresh();
        self::assertSame($start->id(), $this->world->reading->start('ana', $id)->id());
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00 UTC'), $this->world->reading->start('ana', $id)->startedAt());
        self::assertThrown(SeriesNotFound::class, 'No series', fn (): SeriesStart => $this->world->reading->start('ana', self::UNKNOWN));
        self::assertThrown(InvalidSeries::class, 'member', fn (): SeriesStart => $this->world->reading->start(' ', $id));
    }

    public function testReadingTheLastEntryNotReadFinishesEachSeries(): void
    {
        [$course] = $this->world->series('Course', '1', '2');
        [$other] = $this->world->series('Other', '2');

        $this->world->reading->markRead('ana', World::lesson('1'));
        self::assertSame([], $this->world->events->take());

        $this->world->reading->markRead('ana', World::lesson('2'));
        self::assertEquals([new SeriesFinished($course, 'ana'), new SeriesFinished($other, 'ana')], $this->world->events->take());

        $this->world->reading->markRead('ana', World::lesson('2'));
        $this->world->reading->markRead('bob', World::lesson('1'));
        self::assertSame([], $this->world->events->take());
    }

    public function testTheProgressOfEntriesOpenByDate(): void
    {
        [$id, [, , $three]] = $this->world->series('Course', '1', '2', '3');
        $this->world->entries->schedule($three, new DateTimeImmutable('2026-12-05 08:00 UTC'));
        $this->world->reading->markRead('ana', World::lesson('2'));
        $this->world->clock->modify('+1 hour');

        self::assertSame(['open', 'read', 'locked@12-05 08:00'], $this->states('ana', $id));
        $progress = $this->world->reading->progress('ana', $id);
        self::assertSame(1, $progress->read);
        self::assertSame(3, $progress->total);
        self::assertSame(33, $progress->percent());
        self::assertSame('Lesson 1', $progress->next?->title());
        self::assertFalse($progress->isFinished());
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00 UTC'), $progress->startedAt);
        self::assertSame('Course', $progress->series->title());
        self::assertEquals(new DateTimeImmutable('2026-12-03 10:00 UTC'), $progress->entries[1]->readAt);
        self::assertNull($progress->entries[0]->readAt);

        $this->world->clock->modify('2026-12-05 08:00 UTC');
        self::assertSame(['open', 'read', 'open@12-05 08:00'], $this->states('ana', $id));
        self::assertSame(['open', 'open', 'open@12-05 08:00'], $this->states('bob', $id));
        self::assertNull($this->world->reading->progress('bob', $id)->startedAt);
    }

    public function testEveryEntryReadFinishesTheProgress(): void
    {
        [$id] = $this->world->series('Course', '1', '2', '3');

        foreach (['1', '2'] as $lesson) {
            $this->world->reading->markRead('ana', World::lesson($lesson));
        }

        $this->refresh();
        self::assertSame(66, $this->world->reading->progress('ana', $id)->percent());
        self::assertSame('Lesson 3', $this->world->reading->progress('ana', $id)->next?->title());

        $this->world->reading->markRead('ana', World::lesson('3'));
        $this->refresh();
        $progress = $this->world->reading->progress('ana', $id);
        self::assertSame(100, $progress->percent());
        self::assertTrue($progress->isFinished());
        self::assertNull($progress->next);

        [$empty] = $this->world->series('Empty');
        self::assertSame(0, $this->world->reading->progress('ana', $empty)->percent());
        self::assertFalse($this->world->reading->progress('ana', $empty)->isFinished());
        self::assertThrown(SeriesNotFound::class, 'No series', fn (): ReadingProgress => $this->world->reading->progress('ana', self::UNKNOWN));
    }

    public function testEntriesOpenInTurn(): void
    {
        [$id, [, $two]] = $this->world->series('Course', '1', '2', '3');
        $this->world->catalog->unlockBy($id, Unlock::Sequential);
        $this->world->entries->schedule($two, new DateTimeImmutable('2026-12-04 09:00 UTC'));

        self::assertSame(['open', 'locked', 'locked'], $this->states('ana', $id));

        $this->world->reading->markRead('ana', World::lesson('1'));
        self::assertSame(['read', 'locked@12-04 09:00', 'locked'], $this->states('ana', $id));

        $this->world->clock->modify('2026-12-04 10:00 UTC');
        $this->world->reading->markRead('ana', World::lesson('2'));
        $this->world->clock->modify('+1 hour');
        self::assertSame(['read', 'read@12-04 09:00', 'open@12-04 10:00'], $this->states('ana', $id));

        $this->world->entries->schedule($two, new DateTimeImmutable('2026-12-01 09:00 UTC'));
        self::assertSame(['read', 'read@12-03 10:00', 'open@12-04 10:00'], $this->states('ana', $id));
        self::assertSame('Lesson 3', $this->world->reading->progress('ana', $id)->next?->title());
    }

    public function testAnEntryReadInOneSeriesCountsInTheOthers(): void
    {
        [$id] = $this->world->series('Course', '1', '2');
        $this->world->catalog->unlockBy($id, Unlock::Sequential);
        $this->world->series('Other', '1');

        $this->world->reading->markRead('ana', World::lesson('1'));

        self::assertSame(['read', 'open@12-03 10:00'], $this->states('ana', $id));
    }

    public function testEntriesOpenByDrip(): void
    {
        [$id, [, , $three]] = $this->world->series('Course', '1', '2', '3', '4');
        $this->world->catalog->unlockBy($id, Unlock::Drip, 'P1W');
        $this->world->entries->schedule($three, new DateTimeImmutable('2026-12-31 09:00 UTC'));

        self::assertSame(['open', 'locked', 'locked', 'locked'], $this->states('ana', $id));

        $this->world->clock->modify('2026-12-04 08:00 UTC');
        $this->world->reading->start('ana', $id);
        self::assertSame(['open', 'locked@12-11 08:00', 'locked@12-31 09:00', 'locked@12-25 08:00'], $this->states('ana', $id));

        $this->world->clock->modify('2026-12-11 08:00 UTC');
        self::assertSame(['open', 'open@12-11 08:00', 'locked@12-31 09:00', 'locked@12-25 08:00'], $this->states('ana', $id));
        self::assertSame('Lesson 1', $this->world->reading->progress('ana', $id)->next?->title());
    }

    public function testADripCountsOnTheCalendar(): void
    {
        [$id] = $this->world->series('Course', '1', '2', '3');
        $this->world->catalog->unlockBy($id, Unlock::Drip, 'P1M');
        $this->world->clock->modify('2027-01-31 12:00 UTC');
        $this->world->reading->markRead('ana', World::lesson('1'));

        self::assertSame(['read', 'locked@03-03 12:00', 'locked@03-31 12:00'], $this->states('ana', $id));
    }

    public function testTheExportOfAMember(): void
    {
        [$id] = $this->world->series('Course', '1', '2');
        $this->world->reading->start('ana', $id);
        $this->world->clock->modify('+1 hour');
        $this->world->reading->markRead('ana', World::lesson('2'));
        $this->world->clock->modify('+1 hour');
        $this->world->reading->markRead('ana', World::lesson('1'));
        $this->world->reading->markRead('bob', World::lesson('1'));
        $this->refresh();

        self::assertSame([
            'starts' => [['series_id' => $id, 'started_at' => '2026-12-03T10:00:00+00:00']],
            'readings' => [
                ['target_type' => 'lesson', 'target_id' => '2', 'read_at' => '2026-12-03T11:00:00+00:00'],
                ['target_type' => 'lesson', 'target_id' => '1', 'read_at' => '2026-12-03T12:00:00+00:00'],
            ],
        ], $this->world->privacy->export('ana'));
        self::assertSame(['starts' => [], 'readings' => []], $this->world->privacy->export('carl'));
        self::assertThrown(InvalidSeries::class, 'member', fn (): array => $this->world->privacy->export(''));
    }

    public function testAMemberIsForgotten(): void
    {
        [$id] = $this->world->series('Course', '1', '2');
        $this->world->reading->markRead('ana', World::lesson('1'));
        $this->world->reading->markRead('ana', World::lesson('2'));
        $this->world->reading->markRead('bob', World::lesson('1'));

        self::assertSame(3, $this->world->privacy->forget('ana'));
        $this->refresh();

        self::assertSame(['starts' => [], 'readings' => []], $this->world->privacy->export('ana'));
        self::assertSame(0, $this->world->reading->progress('ana', $id)->read);
        self::assertSame(1, $this->world->reading->progress('bob', $id)->read);
        self::assertSame(0, $this->world->privacy->forget('ana'));
        self::assertThrown(InvalidSeries::class, 'member', fn (): int => $this->world->privacy->forget('a@b'));
    }
}
