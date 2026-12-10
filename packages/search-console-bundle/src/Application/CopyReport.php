<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Application;

/**
 * What one copy of a property did, type of search by type of search.
 */
final readonly class CopyReport
{
    /**
     * @param list<TypeCopy> $types
     */
    public function __construct(
        public string $property,
        public array $types,
    ) {
    }

    /**
     * The days written, every type of search counted.
     */
    public function days(): int
    {
        return array_sum(array_map(static fn (TypeCopy $copy): int => $copy->days, $this->types));
    }

    /**
     * The detailed rows written, every type of search counted.
     */
    public function rows(): int
    {
        return array_sum(array_map(static fn (TypeCopy $copy): int => $copy->rows, $this->types));
    }
}
