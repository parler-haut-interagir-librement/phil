<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

/**
 * What one rule gave in a comparison, to show the person who decides: the field, whether it was compared, its
 * similarity, the level it reached and its weight in bits.
 */
final readonly class FieldScore
{
    public function __construct(
        public string $field,
        public FieldOutcome $outcome,
        public ?float $similarity = null,
        public ?int $level = null,
        public float $weight = 0.0,
    ) {
    }

    /**
     * Whether this field speaks against the records being the same thing.
     */
    public function contradicts(): bool
    {
        return $this->weight < 0.0;
    }

    /**
     * Whether this field speaks for the records being the same thing.
     */
    public function supports(): bool
    {
        return $this->weight > 0.0;
    }
}
