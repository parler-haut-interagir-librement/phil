<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\TasksBundle\Domain\Identifier;

/**
 * A task's link to a target of the application, with the title the target had, and the moment the application said
 * the target was removed, when it did: the link stays, and says so.
 */
final readonly class Link
{
    public string $label;

    public ?DateTimeImmutable $removedAt;

    public function __construct(public Target $target, string $label, ?DateTimeImmutable $removedAt = null)
    {
        $this->label = Identifier::label($label);
        $this->removedAt = $removedAt instanceof DateTimeImmutable ? Identifier::instant($removedAt) : null;
    }

    public function isRemoved(): bool
    {
        return $this->removedAt instanceof DateTimeImmutable;
    }
}
