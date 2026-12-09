<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\TasksBundle\Domain\Identifier;

/**
 * An item of a task's checklist — a sub-task —: its text, and the moment it was checked, when it was.
 */
final readonly class ChecklistItem
{
    public string $label;

    public ?DateTimeImmutable $doneAt;

    public function __construct(string $label, ?DateTimeImmutable $doneAt = null)
    {
        $this->label = Identifier::line($label, Identifier::MAX_ITEM_LENGTH, 'checklist item');
        $this->doneAt = $doneAt instanceof DateTimeImmutable ? Identifier::instant($doneAt) : null;
    }

    public function isDone(): bool
    {
        return $this->doneAt instanceof DateTimeImmutable;
    }
}
