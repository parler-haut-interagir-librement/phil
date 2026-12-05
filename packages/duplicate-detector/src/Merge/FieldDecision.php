<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Merge;

/**
 * The value a field takes in a merge, the record it comes from, and every record's value, to show beside it.
 *
 * A conflict is a field where the records hold different values; it is resolved when a person chose the record whose
 * value wins.
 */
final readonly class FieldDecision
{
    /**
     * @param array<string, string|null> $values every record's value, by identifier, the survivor first
     */
    public function __construct(
        public string $field,
        public ?string $value,
        public ?string $from,
        public array $values,
        public bool $conflict,
        public bool $chosen,
    ) {
    }

    /**
     * Whether a person still has to choose the value of this field.
     */
    public function isUnresolved(): bool
    {
        return $this->conflict && !$this->chosen;
    }
}
