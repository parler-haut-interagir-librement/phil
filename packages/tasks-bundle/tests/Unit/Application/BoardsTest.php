<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Application;

use Phil\TasksBundle\Application\Access;
use Phil\TasksBundle\Application\Boards;
use Phil\TasksBundle\Domain\Event\BoardCreated;
use Phil\TasksBundle\Domain\Exception\BoardNotFound;
use Phil\TasksBundle\Domain\Exception\ColumnNotFound;
use Phil\TasksBundle\Domain\Exception\ConcurrentChange;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Exception\LimitReached;
use Phil\TasksBundle\Domain\Exception\NotAllowed;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Phil\TasksBundle\Infrastructure\Memory\InMemoryTaskRepository;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\TasksBundle\Tests\Unit\Fixture\TeamRules;
use Phil\TasksBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Boards::class)]
#[CoversClass(Access::class)]
#[CoversClass(BoardNotFound::class)]
#[CoversClass(NotAllowed::class)]
#[CoversClass(LimitReached::class)]
#[CoversClass(ConcurrentChange::class)]
final class BoardsTest extends TestCase
{
    use AssertsThrown;

    /**
     * @return list<string>
     */
    private function names(Board $board): array
    {
        return array_map(static fn (Column $column): string => $column->name, $board->columns());
    }

    public function testABoardWithTheDefaultColumns(): void
    {
        $world = new World();
        $board = $world->boards->create('ana', 'crew', 'Convention');

        self::assertSame(['To do', 'In progress', 'Done'], $this->names($board));
        self::assertSame([false, false, true], array_map(static fn (Column $column): bool => $column->done, $board->columns()));
        self::assertSame([null, null, null], array_map(static fn (Column $column): ?int => $column->wipLimit, $board->columns()));
        self::assertSame('UTC', $board->timezone());
        self::assertSame('ana', $board->createdBy());
        self::assertSame('2026-12-07T09:00:00+00:00', $board->createdAt()->format(\DATE_ATOM));
        self::assertEquals([new BoardCreated($board->id(), 'crew', 'ana')], $world->events->take());
        self::assertEquals($board, $world->repository->board($board->id()));
        self::assertNotSame($board->columns()[0]->id, $board->columns()[1]->id);
    }

    public function testABoardWithItsOwnColumns(): void
    {
        $world = new World();
        $board = $world->boards->create('ana', 'crew', 'Festival', 'America/Toronto', [['name' => 'Ideas'], ['name' => 'Doing', 'wip' => 3], ['name' => 'Shipped', 'done' => true], ['name' => 'Dropped', 'done' => true]]);

        self::assertSame(['Ideas', 'Doing', 'Shipped', 'Dropped'], $this->names($board));
        self::assertSame(3, $board->columns()[1]->wipLimit);
        self::assertTrue($board->columns()[3]->done);
        self::assertSame('America/Toronto', $board->timezone());
    }

    public function testOnlyAManagerCreatesABoard(): void
    {
        $world = new World();

        self::assertThrown(NotAllowed::class, 'The member does not manage the team.', static fn (): Board => $world->boards->create('bob', 'crew', 'Mine'));
        self::assertThrown(NotAllowed::class, 'manage', static fn (): Board => $world->boards->create('ana', 'other', 'Theirs'));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): Board => $world->boards->create('', 'crew', 'B'));
        self::assertThrown(InvalidTask::class, 'A team is', static fn (): Board => $world->boards->create('ana', 'a team', 'B'));
        self::assertSame([], $world->events->take());
        self::assertSame(0, $world->repository->countBoards('crew'));
    }

    public function testATeamKeepsSoManyBoards(): void
    {
        $world = new World(maxBoards: 2);
        $world->boards->create('ana', 'crew', 'One');
        $world->boards->archive('ana', $world->boards->create('ana', 'crew', 'Two')->id());
        $world->events->take();

        self::assertThrown(LimitReached::class, 'A team keeps at most 2 boards.', static fn (): Board => $world->boards->create('ana', 'crew', 'Three'));
        self::assertSame([], $world->events->take());
        self::assertSame(2, $world->repository->countBoards('crew'));
        self::assertSame('Theirs', $world->boards->create('dan', 'other', 'Theirs')->name());
    }

    public function testTheBoundsOfTheBoards(): void
    {
        $repository = new InMemoryTaskRepository();
        $clock = new MockClock();

        self::assertInstanceOf(Boards::class, new Boards($repository, new TeamRules(), $clock, null, 1));
        self::assertInstanceOf(Boards::class, new Boards($repository, new TeamRules(), $clock, null, 1_000));

        foreach ([0, 1_001] as $max) {
            self::assertThrown(InvalidTask::class, 'A team keeps 1 to 1000 boards at most.', static fn (): Boards => new Boards($repository, new TeamRules(), $clock, null, $max));
        }

        $board = new Boards($repository, new TeamRules(), $clock)->create('ana', 'crew', 'Without events');
        self::assertSame('Without events', $board->name());
    }

    public function testABoardIsSeenByItsTeamOnly(): void
    {
        $world = new World();
        $board = $world->board();

        self::assertSame($board->id(), $world->boards->get('cat', $board->id())->id());
        self::assertThrown(BoardNotFound::class, 'No board "'.$board->id().'".', static fn (): Board => $world->boards->get('dan', $board->id()));
        self::assertThrown(BoardNotFound::class, 'No board "01JKB00000000000000000000Z".', static fn (): Board => $world->boards->get('ana', '01JKB00000000000000000000Z'));
        self::assertThrown(BoardNotFound::class, 'No board "'.str_repeat('Z', 26).'".', static fn (): Board => $world->boards->get('ana', str_repeat('Z', 26)));
        self::assertThrown(InvalidTask::class, 'The board identifier', static fn (): Board => $world->boards->get('ana', 'nope'));
        self::assertThrown(InvalidTask::class, 'A member is', static fn (): Board => $world->boards->get('a@b', $board->id()));
    }

    public function testTheBoardsOfATeam(): void
    {
        $world = new World();
        $two = $world->board('Two');
        $one = $world->board('one');
        $world->boards->archive('ana', $two->id());
        $world->boards->create('dan', 'other', 'Elsewhere');

        self::assertSame(['one'], array_map(static fn (Board $board): string => $board->name(), $world->boards->boards('bob', 'crew')));
        self::assertSame(['Two'], array_map(static fn (Board $board): string => $board->name(), $world->boards->boards('bob', 'crew', true)));
        self::assertSame($one->id(), $world->boards->boards('bob', 'crew')[0]->id());
        self::assertThrown(NotAllowed::class, 'The member does not belong to the team.', static fn (): array => $world->boards->boards('dan', 'crew'));
        self::assertThrown(InvalidTask::class, 'A team is', static fn (): array => $world->boards->boards('ana', ''));
    }

    public function testChangingABoard(): void
    {
        $world = new World();
        $board = $world->board();
        [$todo, $doing, $done] = array_map(static fn (Column $column): string => $column->id, $board->columns());

        self::assertSame('Festival', $world->boards->rename('ana', $board->id(), 'Festival')->name());

        $review = $world->boards->addColumn('ana', $board->id(), 'Review', 2, 4);
        self::assertSame('Review', $review->name);
        self::assertSame(4, $review->wipLimit);
        self::assertFalse($review->done);

        $dropped = $world->boards->addColumn('ana', $board->id(), 'Dropped', done: true);
        self::assertTrue($dropped->done);
        self::assertNull($dropped->wipLimit);

        self::assertSame(['To do', 'In progress', 'Review', 'Done', 'Dropped'], $this->names($world->boards->get('ana', $board->id())));
        self::assertSame('Underway', $world->boards->renameColumn('ana', $board->id(), $doing, 'Underway')->column($doing)->name);
        self::assertSame(5, $world->boards->limitColumn('ana', $board->id(), $doing, 5)->column($doing)->wipLimit);
        self::assertNull($world->boards->limitColumn('ana', $board->id(), $doing, null)->column($doing)->wipLimit);
        self::assertSame(['Underway', 'To do', 'Review', 'Done', 'Dropped'], $this->names($world->boards->moveColumn('ana', $board->id(), $todo, 1)));
        self::assertSame(['Underway', 'To do', 'Done', 'Dropped'], $this->names($world->boards->removeColumn('ana', $board->id(), $review->id)));

        $kept = $world->repository->board($board->id());
        self::assertSame('Festival', $kept?->name());
        self::assertSame(['Underway', 'To do', 'Done', 'Dropped'], $this->names($kept));
        self::assertSame(8, $kept->revision());
        self::assertThrown(ColumnNotFound::class, null, static fn (): Board => $world->boards->renameColumn('ana', $board->id(), $review->id, 'X'));
        self::assertThrown(ColumnNotFound::class, null, static fn (): Board => $world->boards->limitColumn('ana', $board->id(), $review->id, 1));
        self::assertThrown(ColumnNotFound::class, null, static fn (): Board => $world->boards->removeColumn('ana', $board->id(), $review->id));
        self::assertThrown(InvalidTask::class, 'A done column has no work-in-progress limit.', static fn (): Board => $world->boards->limitColumn('ana', $board->id(), $done, 3));
    }

    public function testOnlyAManagerChangesABoard(): void
    {
        $world = new World();
        $board = $world->board();

        self::assertThrown(NotAllowed::class, 'The member does not manage the team.', static fn (): Board => $world->boards->rename('bob', $board->id(), 'Mine'));
        self::assertThrown(BoardNotFound::class, null, static fn (): Board => $world->boards->rename('dan', $board->id(), 'Mine'));
        self::assertSame('Convention', $world->repository->board($board->id())?->name());
    }

    public function testAColumnIsTakenAwayOnceEmpty(): void
    {
        $world = new World();
        $board = $world->board();
        $todo = World::column($board, 0);
        $task = $world->task($board);

        self::assertThrown(InvalidTask::class, 'A column is taken away once empty: move its tasks first.', static fn (): Board => $world->boards->removeColumn('ana', $board->id(), $todo));

        $world->tasks->remove('bob', $task->id());
        self::assertSame(['In progress', 'Done'], $this->names($world->boards->removeColumn('ana', $board->id(), $todo)));
    }

    public function testArchiving(): void
    {
        $world = new World();
        $board = $world->board();
        $archived = $world->boards->archive('ana', $board->id());

        self::assertSame('2026-12-07T09:00:00+00:00', $archived->archivedAt()?->format(\DATE_ATOM));
        self::assertTrue($world->repository->board($board->id())?->isArchived());

        $world->clock->sleep(60);
        self::assertSame('2026-12-07T09:00:00+00:00', $world->boards->archive('ana', $board->id())->archivedAt()?->format(\DATE_ATOM));
        self::assertFalse($world->boards->unarchive('ana', $board->id())->isArchived());
        self::assertFalse($world->repository->board($board->id())->isArchived());
    }

    public function testAChangeOfABoardChangedMeanwhileWritesNothing(): void
    {
        $world = new World();
        $board = $world->board();
        $stale = $world->repository->board($board->id());
        self::assertNotNull($stale);
        $world->boards->rename('ana', $board->id(), 'Fresh');
        $stale->rename('Stale');

        self::assertThrown(ConcurrentChange::class, 'The board "'.$board->id().'" changed', static fn () => $world->repository->updateBoard($stale));
        self::assertSame('Fresh', $world->repository->board($board->id())?->name());
    }
}
