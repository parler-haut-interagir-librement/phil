<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Model;

use DateTimeImmutable;
use Phil\TasksBundle\Domain\Exception\ColumnNotFound;
use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Identifier;
use Phil\TasksBundle\Domain\ValueObject\Column;

/**
 * A kanban board of a team: its name, the time zone its repeating tasks keep, and its columns in order, each with its
 * work-in-progress limit, some of them done. A board always keeps a column that is not done, where work starts. Every
 * write is conditional on the revision it was read at.
 */
final class Board
{
    private readonly string $id;

    private readonly string $team;

    private string $name;

    private readonly string $timezone;

    /** @var list<Column> */
    private array $columns;

    private ?string $createdBy;

    private readonly DateTimeImmutable $createdAt;

    private ?DateTimeImmutable $archivedAt = null;

    private int $revision = 0;

    /**
     * @param list<Column> $columns
     */
    public function __construct(string $id, string $team, string $name, string $timezone, array $columns, ?string $createdBy, DateTimeImmutable $createdAt)
    {
        $this->id = Identifier::id($id, 'board');
        $this->team = Identifier::team($team);
        $this->name = Identifier::line($name, Identifier::MAX_BOARD_NAME_LENGTH, 'board name');
        $this->timezone = Identifier::timezone($timezone);
        $this->columns = $this->checked($columns);
        $this->createdBy = null === $createdBy ? null : Identifier::member($createdBy);
        $this->createdAt = Identifier::instant($createdAt);
    }

    /**
     * A board as it was stored.
     *
     * @param list<Column> $columns
     */
    public static function restore(string $id, string $team, string $name, string $timezone, array $columns, ?string $createdBy, DateTimeImmutable $createdAt, ?DateTimeImmutable $archivedAt, int $revision): self
    {
        $board = new self($id, $team, $name, $timezone, $columns, $createdBy, $createdAt);
        $board->archivedAt = $archivedAt instanceof DateTimeImmutable ? Identifier::instant($archivedAt) : null;
        $board->revision = $revision;

        return $board;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function team(): string
    {
        return $this->team;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function timezone(): string
    {
        return $this->timezone;
    }

    /**
     * @return list<Column>
     */
    public function columns(): array
    {
        return $this->columns;
    }

    /**
     * @throws ColumnNotFound when the board has no column by that identifier
     */
    public function column(string $id): Column
    {
        return array_find($this->columns, static fn (Column $column): bool => $column->id === $id) ?? throw ColumnNotFound::of($id);
    }

    /** The first column that is not done, where work starts: a board always keeps one. */
    public function openColumn(): Column
    {
        $column = array_find($this->columns, static fn (Column $column): bool => !$column->done);
        \assert($column instanceof Column);

        return $column;
    }

    /** The first done column, where finished tasks go; null when the board has none. */
    public function doneColumn(): ?Column
    {
        return array_find($this->columns, static fn (Column $column): bool => $column->done);
    }

    public function createdBy(): ?string
    {
        return $this->createdBy;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function archivedAt(): ?DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt instanceof DateTimeImmutable;
    }

    /** The revision the board was read at; every write is conditional on it. */
    public function revision(): int
    {
        return $this->revision;
    }

    /** The write went through: the board is now at the next revision. */
    public function revisionSaved(): void
    {
        ++$this->revision;
    }

    public function rename(string $name): void
    {
        $this->name = Identifier::line($name, Identifier::MAX_BOARD_NAME_LENGTH, 'board name');
    }

    /**
     * Adds the column at a place among the others, from 0, or last when null or past the end.
     */
    public function addColumn(Column $column, ?int $position = null): void
    {
        $columns = $this->columns;
        array_splice($columns, $this->place($position, \count($columns)), 0, [$column]);
        $this->columns = $this->checked($columns);
    }

    /**
     * Replaces the column of the same identifier: renamed, or limited.
     */
    public function replaceColumn(Column $column): void
    {
        $this->column($column->id);
        $this->columns = $this->checked(array_map(static fn (Column $kept): Column => $kept->id === $column->id ? $column : $kept, $this->columns));
    }

    /**
     * Moves the column to a place among the others, from 0, or last when past the end.
     */
    public function moveColumn(string $id, int $position): void
    {
        $columns = $this->columns;
        $moved = array_splice($columns, $this->indexOf($id), 1);
        array_splice($columns, $this->place($position, \count($columns)), 0, $moved);
        $this->columns = $this->checked($columns);
    }

    /**
     * Takes the column away; the caller checks first that no task sits in it.
     */
    public function removeColumn(string $id): void
    {
        $columns = $this->columns;
        array_splice($columns, $this->indexOf($id), 1);
        $this->columns = $this->checked($columns);
    }

    /** Archives the board; the first date is kept. */
    public function archive(DateTimeImmutable $at): void
    {
        $this->archivedAt ??= Identifier::instant($at);
    }

    public function unarchive(): void
    {
        $this->archivedAt = null;
    }

    /** Forgets the member who created the board, for an erasure; false when no member was kept. */
    public function forgetCreator(): bool
    {
        $changed = null !== $this->createdBy;
        $this->createdBy = null;

        return $changed;
    }

    private function indexOf(string $id): int
    {
        $index = array_find_key($this->columns, static fn (Column $column): bool => $column->id === $id);

        return \is_int($index) ? $index : throw ColumnNotFound::of($id);
    }

    private function place(?int $position, int $count): int
    {
        if (null !== $position && $position < 0) {
            throw InvalidTask::because('A place among the columns starts at 0.');
        }

        return min($position ?? $count, $count);
    }

    /**
     * @param list<Column> $columns
     *
     * @return list<Column>
     */
    private function checked(array $columns): array
    {
        if ([] === $columns || \count($columns) > Identifier::MAX_COLUMNS) {
            throw InvalidTask::because(\sprintf('A board has 1 to %d columns.', Identifier::MAX_COLUMNS));
        }

        $ids = [];
        $names = [];
        $open = false;

        foreach ($columns as $column) {
            if (\in_array($column->id, $ids, true) || \in_array($column->nameKey(), $names, true)) {
                throw InvalidTask::because(\sprintf('The column "%s" is on the board twice, by its identifier or its name.', $column->name));
            }

            $ids[] = $column->id;
            $names[] = $column->nameKey();
            $open = $open || !$column->done;
        }

        if (!$open) {
            throw InvalidTask::because('A board keeps a column that is not done, where work starts.');
        }

        return $columns;
    }
}
