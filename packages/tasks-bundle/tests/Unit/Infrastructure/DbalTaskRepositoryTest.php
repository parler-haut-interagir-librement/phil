<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\TasksBundle\Domain\Contract\TaskRepositoryInterface;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Link;
use Phil\TasksBundle\Domain\ValueObject\Target;
use Phil\TasksBundle\Infrastructure\Doctrine\DbalTaskRepository;
use Phil\TasksBundle\Infrastructure\Doctrine\TaskTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Throwable;

#[CoversClass(DbalTaskRepository::class)]
#[CoversClass(TaskTables::class)]
final class DbalTaskRepositoryTest extends RepositoryContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (TaskTables::configure(Schema::editor()->create(), $this->connection->getDatabasePlatform())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    #[Override]
    protected function store(): TaskRepositoryInterface
    {
        return new DbalTaskRepository($this->connection);
    }

    public function testNothingIsLeftInATransaction(): void
    {
        $this->board(self::B1);
        $task = $this->task(self::T1, assignees: ['cat']);
        $task->retitle('New');
        $this->store()->updateTask($task);
        $this->store()->removeTask($task);
        $this->store()->transactional(static fn (): int => 1);

        self::assertFalse($this->connection->isTransactionActive());
    }

    public function testAnErrorUndoesTheWritesOfTheTask(): void
    {
        $task = $this->task(self::T1, assignees: ['cat']);
        $this->connection->executeStatement('DROP TABLE '.TaskTables::LINKS);
        $task->retitle('New');

        self::assertThrown(TableNotFoundException::class, null, fn () => $this->store()->updateTask($task));
        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame(0, $task->revision());
        self::assertSame('Task '.self::T1, $this->connection->fetchOne('SELECT title FROM '.TaskTables::TASKS));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.TaskTables::ASSIGNEES));

        self::assertThrown(TableNotFoundException::class, null, fn (): Task => $this->task(self::T2, assignees: ['cat']));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.TaskTables::TASKS));

        self::assertThrown(TableNotFoundException::class, null, fn () => $this->store()->removeTask($task));
        self::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.TaskTables::ASSIGNEES));
    }

    public function testTheIndexRowsFollowTheTask(): void
    {
        $task = $this->task(self::T1, assignees: ['cat', 'bob']);
        $task->unassign('bob');
        $this->store()->updateTask($task);

        self::assertSame([['task_id' => self::T1, 'member' => 'cat']], $this->connection->fetchAllAssociative('SELECT * FROM '.TaskTables::ASSIGNEES));
        self::assertSame([], $this->connection->fetchAllAssociative('SELECT * FROM '.TaskTables::LINKS));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function brokenTasks(): iterable
    {
        yield 'a label that is not a text' => ['items', "'[{\"label\":5,\"done\":null}]'", 'A stored column holds a text.'];
        yield 'assignees that are not JSON' => ['assignees', "'{'", 'A stored list is not JSON.'];
        yield 'assignees that are a scalar' => ['assignees', "'7'", 'A stored list is not JSON.'];
        yield 'a link without a label' => ['links', "'[{\"type\":\"room\",\"id\":\"1\",\"removed\":null}]'", 'A stored object has no "label".'];
        yield 'a link that is not an object' => ['links', "'[1]'", 'A stored object has no "type".'];
        yield 'an instant that is not one' => ['items', "'[{\"label\":\"I\",\"done\":\"yesterday\"}]'", 'A stored instant is not one.'];
        yield 'a position that is not a number' => ['position', "'first'", 'A stored column holds a whole number.'];
        yield 'a creation that is not an instant' => ['created_at', "'soon'", 'Could not convert'];
        yield 'nested too deep' => ['items', "'[{\"label\":[1]}]'", 'A stored list is not JSON.'];
        yield 'items that are not a list' => ['items', "'{\"a\":{\"label\":\"I\",\"done\":null}}'", 'A stored list is not JSON.'];
        yield 'links that are not a list' => ['links', "'{\"a\":{\"type\":\"room\",\"id\":\"1\",\"label\":\"L\",\"removed\":null}}'", 'A stored list is not JSON.'];
    }

    #[DataProvider('brokenTasks')]
    public function testAStoredTaskThatIsNotOneIsRefused(string $column, string $value, string $message): void
    {
        $this->task(self::T1);
        $this->connection->executeStatement('UPDATE '.TaskTables::TASKS.' SET '.$column.' = '.$value);

        self::assertThrown(Throwable::class, $message, fn (): ?Task => $this->store()->task(self::T1));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function brokenBoards(): iterable
    {
        yield 'columns without a name' => ['columns', "'[{\"id\":\"01JKC0000000000000000000T0\",\"wip\":null,\"done\":false}]'", 'A stored object has no "name".'];
        yield 'a limit that is not a number' => ['columns', "'[{\"id\":\"01JKC0000000000000000000T0\",\"name\":\"T\",\"wip\":\"two\",\"done\":false}]'", 'A stored column holds a whole number.'];
        yield 'a revision that is not a number' => ['revision', "'one'", 'A stored column holds a whole number.'];
        yield 'columns that are not a list' => ['columns', "'{\"a\":{\"id\":\"01JKC0000000000000000000T0\",\"name\":\"T\",\"wip\":null,\"done\":false}}'", 'A stored list is not JSON.'];
        yield 'an archive that is not an instant' => ['archived_at', "'soon'", 'Could not convert'];
    }

    #[DataProvider('brokenBoards')]
    public function testAStoredBoardThatIsNotOneIsRefused(string $column, string $value, string $message): void
    {
        $this->board(self::B1);
        $this->connection->executeStatement('UPDATE '.TaskTables::BOARDS.' SET '.$column.' = '.$value);

        self::assertThrown(Throwable::class, $message, fn (): ?Board => $this->store()->board(self::B1));
    }

    public function testRemovingATaskTakesAwayItsIndexRowsOnly(): void
    {
        $task = $this->task(self::T1, assignees: ['cat'], link: new Target('room', '1'));
        $this->task(self::T2, assignees: ['cat'], link: new Target('room', '1'));
        $this->store()->removeTask($task);

        self::assertSame([['task_id' => self::T2, 'member' => 'cat']], $this->connection->fetchAllAssociative('SELECT * FROM '.TaskTables::ASSIGNEES));
        self::assertSame([['task_id' => self::T2, 'target_type' => 'room', 'target_id' => '1']], $this->connection->fetchAllAssociative('SELECT * FROM '.TaskTables::LINKS));
    }

    public function testTheJsonIsWrittenWithoutEscapingSlashesOrLetters(): void
    {
        $task = new Task(self::T1, self::B1, self::TODO, 'T', null, self::at('2026-12-07'));
        $task->link(new Link(new Target('room', '1'), 'Salle A/B é'));
        $this->store()->insertTask($task);

        $links = $this->connection->fetchOne('SELECT links FROM '.TaskTables::TASKS);
        self::assertIsString($links);
        self::assertStringContainsString('"Salle A/B é"', $links);
    }

    public function testADoneColumnIsReadAsSuch(): void
    {
        $this->board(self::B1);
        $this->connection->executeStatement('UPDATE '.TaskTables::BOARDS.' SET columns = ?', ['[{"id":"01JKC0000000000000000000T0","name":"T","wip":2,"done":false},{"id":"01JKC0000000000000000000F0","name":"F","wip":null,"done":1}]']);

        $board = $this->store()->board(self::B1);
        self::assertSame(2, $board?->columns()[0]->wipLimit);
        self::assertFalse($board->columns()[1]->done);
    }
}
