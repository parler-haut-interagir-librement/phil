<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\TasksBundle\Domain\Exception\ColumnNotFound;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\ValueObject\Column;
use Phil\TasksBundle\Tests\Unit\Fixture\AssertsThrown;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Board::class)]
#[CoversClass(Column::class)]
#[CoversClass(ColumnNotFound::class)]
final class BoardTest extends TestCase
{
    use AssertsThrown;

    private const string BOARD = '01JKB00000000000000000000A';

    private const string TODO = '01JKC0000000000000000000T0';

    private const string DOING = '01JKC0000000000000000000D0';

    private const string DONE = '01JKC0000000000000000000F0';

    private const string MORE = '01JKC0000000000000000000M0';

    /**
     * @param list<Column>|null $columns
     */
    private static function board(?array $columns = null): Board
    {
        return new Board(self::BOARD, 'crew', ' Convention ', 'America/Toronto', $columns ?? [
            new Column(self::TODO, 'To do'),
            new Column(self::DOING, 'Doing', 2),
            new Column(self::DONE, 'Done', done: true),
        ], 'ana', new DateTimeImmutable('2026-12-07 04:00:00-05:00'));
    }

    /**
     * @return list<string>
     */
    private function names(Board $board): array
    {
        return array_map(static fn (Column $column): string => $column->name, $board->columns());
    }

    public function testABoard(): void
    {
        $board = self::board();

        self::assertSame(self::BOARD, $board->id());
        self::assertSame('crew', $board->team());
        self::assertSame('Convention', $board->name());
        self::assertSame('America/Toronto', $board->timezone());
        self::assertSame(['To do', 'Doing', 'Done'], $this->names($board));
        self::assertSame('ana', $board->createdBy());
        self::assertSame('2026-12-07T09:00:00+00:00', $board->createdAt()->format(\DATE_ATOM));
        self::assertNull($board->archivedAt());
        self::assertFalse($board->isArchived());
        self::assertSame(0, $board->revision());
        self::assertSame(self::DOING, $board->column(self::DOING)->id);
        self::assertSame(self::TODO, $board->openColumn()->id);
        self::assertSame(self::DONE, $board->doneColumn()?->id);
        self::assertNull(new Board(self::BOARD, 'crew', 'B', 'UTC', [new Column(self::TODO, 'To do')], null, new DateTimeImmutable())->createdBy());

        $board->revisionSaved();
        self::assertSame(1, $board->revision());
    }

    public function testTheOpenColumnIsTheFirstNotDone(): void
    {
        $board = self::board([new Column(self::DONE, 'Done', done: true), new Column(self::DOING, 'Doing'), new Column(self::TODO, 'Later')]);

        self::assertSame(self::DOING, $board->openColumn()->id);
        self::assertSame(self::DONE, $board->doneColumn()?->id);
        self::assertNull(self::board([new Column(self::TODO, 'To do')])->doneColumn());
    }

    public function testAColumnNotThere(): void
    {
        self::assertThrown(ColumnNotFound::class, 'The board has no column "01JKC0000000000000000000M0".', static fn (): Column => self::board()->column(self::MORE));
        self::assertThrown(ColumnNotFound::class, 'no column "'.str_repeat('x', 40).'"', static fn (): Column => self::board()->column(str_repeat('x', 41)));
        self::assertThrown(ColumnNotFound::class, 'no column "?"', static fn (): Column => self::board()->column("\xFF"));
    }

    public function testTheRulesOfTheColumns(): void
    {
        self::assertThrown(InvalidTask::class, 'A board has 1 to 20 columns.', static fn (): Board => self::board([]));

        $many = [];

        for ($i = 0; $i < 21; ++$i) {
            $many[] = new Column(\sprintf('01JKC00000000000000000%04d', $i), 'C'.$i);
        }

        self::assertThrown(InvalidTask::class, 'A board has 1 to 20 columns.', static fn (): Board => self::board($many));
        self::assertCount(20, self::board(\array_slice($many, 0, 20))->columns());
        self::assertThrown(InvalidTask::class, 'The column "to do" is on the board twice, by its identifier or its name.', static fn (): Board => self::board([new Column(self::TODO, 'To do'), new Column(self::DOING, 'to do')]));
        self::assertThrown(InvalidTask::class, 'The column "Again" is on the board twice', static fn (): Board => self::board([new Column(self::TODO, 'To do'), new Column(self::TODO, 'Again')]));
        self::assertThrown(InvalidTask::class, 'A board keeps a column that is not done, where work starts.', static fn (): Board => self::board([new Column(self::DONE, 'Done', done: true)]));
    }

    public function testRenamingAndArchiving(): void
    {
        $board = self::board();
        $board->rename(' Festival ');
        $board->archive(new DateTimeImmutable('2026-12-08 10:00:00+01:00'));
        $board->archive(new DateTimeImmutable('2026-12-09 10:00:00'));

        self::assertSame('Festival', $board->name());
        self::assertTrue($board->isArchived());
        self::assertSame('2026-12-08T09:00:00+00:00', $board->archivedAt()?->format(\DATE_ATOM));

        $board->unarchive();
        self::assertNull($board->archivedAt());
        self::assertThrown(InvalidTask::class, 'board name', static fn () => $board->rename(''));
    }

    public function testAddingAColumn(): void
    {
        $board = self::board();
        $board->addColumn(new Column(self::MORE, 'Review'), 2);
        self::assertSame(['To do', 'Doing', 'Review', 'Done'], $this->names($board));

        $last = self::board();
        $last->addColumn(new Column(self::MORE, 'Archive'));
        self::assertSame(['To do', 'Doing', 'Done', 'Archive'], $this->names($last));

        $past = self::board();
        $past->addColumn(new Column(self::MORE, 'Past'), 9);
        self::assertSame(['To do', 'Doing', 'Done', 'Past'], $this->names($past));

        $first = self::board();
        $first->addColumn(new Column(self::MORE, 'Ideas'), 0);
        self::assertSame(['Ideas', 'To do', 'Doing', 'Done'], $this->names($first));

        self::assertThrown(InvalidTask::class, 'A place among the columns starts at 0.', static fn () => self::board()->addColumn(new Column(self::MORE, 'X'), -1));
        self::assertThrown(InvalidTask::class, 'twice', static fn () => self::board()->addColumn(new Column(self::MORE, 'DONE')));
    }

    public function testReplacingMovingAndRemovingAColumn(): void
    {
        $board = self::board();
        $board->replaceColumn($board->column(self::DOING)->renamed('Underway'));
        self::assertSame(['To do', 'Underway', 'Done'], $this->names($board));

        $board->moveColumn(self::TODO, 2);
        self::assertSame(['Underway', 'Done', 'To do'], $this->names($board));

        $board->moveColumn(self::TODO, 0);
        self::assertSame(['To do', 'Underway', 'Done'], $this->names($board));

        $board->moveColumn(self::DONE, 7);
        self::assertSame(['To do', 'Underway', 'Done'], $this->names($board));

        $board->moveColumn(self::DONE, 1);
        self::assertSame(['To do', 'Done', 'Underway'], $this->names($board));

        $board->removeColumn(self::TODO);
        self::assertSame(['Done', 'Underway'], $this->names($board));

        self::assertThrown(InvalidTask::class, 'A board keeps a column that is not done', static fn () => $board->removeColumn(self::DOING));
        self::assertThrown(InvalidTask::class, 'twice', static fn () => $board->replaceColumn($board->column(self::DOING)->renamed('done')));
        self::assertThrown(ColumnNotFound::class, null, static fn () => $board->replaceColumn(new Column(self::MORE, 'M')));
        self::assertThrown(ColumnNotFound::class, null, static fn () => $board->moveColumn(self::MORE, 0));
        self::assertThrown(ColumnNotFound::class, null, static fn () => $board->removeColumn(self::MORE));
        self::assertThrown(InvalidTask::class, 'starts at 0', static fn () => $board->moveColumn(self::DONE, -1));
        self::assertSame(['Done', 'Underway'], $this->names($board));
    }

    public function testRestoringAndForgettingTheCreator(): void
    {
        $board = Board::restore(self::BOARD, 'crew', 'C', 'UTC', [new Column(self::TODO, 'To do')], 'ana', new DateTimeImmutable('2026-12-07 09:00:00 UTC'), new DateTimeImmutable('2026-12-08 05:00:00-05:00'), 7);

        self::assertSame(7, $board->revision());
        self::assertSame('2026-12-08T10:00:00+00:00', $board->archivedAt()?->format(\DATE_ATOM));
        self::assertNull(Board::restore(self::BOARD, 'crew', 'C', 'UTC', [new Column(self::TODO, 'To do')], null, new DateTimeImmutable(), null, 0)->archivedAt());

        self::assertTrue($board->forgetCreator());
        self::assertNull($board->createdBy());
        self::assertFalse($board->forgetCreator());
    }

    public function testAColumn(): void
    {
        $column = new Column(self::TODO, ' To do ', 3);

        self::assertSame('To do', $column->name);
        self::assertSame(3, $column->wipLimit);
        self::assertFalse($column->done);
        self::assertSame('to do', $column->nameKey());
        self::assertSame('Later', $column->renamed('Later')->name);
        self::assertSame(3, $column->renamed('Later')->wipLimit);
        self::assertSame(self::TODO, $column->renamed('Later')->id);
        self::assertNull($column->limited(null)->wipLimit);
        self::assertSame('To do', $column->limited(5)->name);
        self::assertTrue(new Column(self::DONE, 'Done', done: true)->renamed('Over')->done);
        self::assertTrue(new Column(self::DONE, 'Done', done: true)->limited(null)->done);
        self::assertSame('ÉTÉ', new Column(self::TODO, 'ÉTÉ')->name);
        self::assertSame('été', new Column(self::TODO, 'ÉTÉ')->nameKey());

        self::assertThrown(InvalidTask::class, 'A done column has no work-in-progress limit.', static fn (): Column => new Column(self::DONE, 'Done', 3, true));
        self::assertThrown(InvalidTask::class, 'A column name is 1 to 50 characters', static fn (): Column => new Column(self::TODO, str_repeat('n', 51)));
        self::assertThrown(InvalidTask::class, 'work-in-progress limit is 1 to 999', static fn (): Column => new Column(self::TODO, 'T', 0));
        self::assertThrown(InvalidTask::class, 'The column identifier', static fn (): Column => new Column('x', 'T'));
    }
}
