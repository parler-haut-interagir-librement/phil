<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Merge;

/**
 * The value a field takes in a merge, the record it comes from, and every record's value, to show beside it.
 *
 * A conflict is a field where the records hold different values, or where one emptied on purpose what another holds; it is resolved when a person chose the record whose
 * value wins.
 */
final readonly class FieldDecision
{
    /**
     * @param array<string, string|null> $values    every record's value, by identifier, the survivor first
     * @param list<string>               $clearedBy the records that emptied the field on purpose
     */
    public function __construct(
        public string $field,
        public ?string $value,
        public ?string $from,
        public array $values,
        public bool $conflict,
        public bool $chosen,
        public array $clearedBy = [],
    ) {
    }

    /**
     * Whether the merge leaves the field empty on purpose: a record emptied it, or a person chose a record that does not
     * fill it over one that does.
     */
    public function isCleared(): bool
    {
        return $this->isBlank($this->value)
            && ([] !== $this->clearedBy || ($this->chosen && !array_all($this->values, $this->isBlank(...))));
    }

    private function isBlank(?string $value): bool
    {
        return '' === trim($value ?? '');
    }

    /**
     * Whether a person still has to choose the value of this field.
     */
    public function isUnresolved(): bool
    {
        return $this->conflict && !$this->chosen;
    }
}
