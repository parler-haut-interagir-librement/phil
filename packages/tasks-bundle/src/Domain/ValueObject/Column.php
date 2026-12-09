<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\ValueObject;

use Phil\TasksBundle\Domain\Exception\InvalidTask;
use Phil\TasksBundle\Domain\Identifier;

/**
 * A column of a board: its name, its work-in-progress limit, and whether the tasks it holds are done. A done column
 * has no limit: finished work never waits for room.
 */
final readonly class Column
{
    public string $id;

    public string $name;

    public ?int $wipLimit;

    public function __construct(string $id, string $name, ?int $wipLimit = null, public bool $done = false)
    {
        if ($done && null !== $wipLimit) {
            throw InvalidTask::because('A done column has no work-in-progress limit.');
        }

        $this->id = Identifier::id($id, 'column');
        $this->name = Identifier::line($name, Identifier::MAX_COLUMN_NAME_LENGTH, 'column name');
        $this->wipLimit = Identifier::wip($wipLimit);
    }

    public function renamed(string $name): self
    {
        return new self($this->id, $name, $this->wipLimit, $this->done);
    }

    public function limited(?int $wipLimit): self
    {
        return new self($this->id, $this->name, $wipLimit, $this->done);
    }

    /** The key two names of the same board share whatever their case. */
    public function nameKey(): string
    {
        return mb_strtolower($this->name);
    }
}
