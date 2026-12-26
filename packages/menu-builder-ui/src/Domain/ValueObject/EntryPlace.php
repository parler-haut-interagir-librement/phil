<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\ValueObject;

/**
 * Where an entry is: its position among its siblings and its level, both from 1, and the entry that holds it.
 */
final readonly class EntryPlace
{
    public function __construct(
        public int $position,
        public int $count,
        public int $level,
        public ?OutlineEntry $parent,
    ) {
    }
}
