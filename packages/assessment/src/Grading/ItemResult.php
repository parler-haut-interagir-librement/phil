<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

use Phil\Assessment\Score\Decimal;
use Phil\Assessment\Score\Step;

/**
 * The mark of a question of an attempt, out of its highest mark, with the steps that explain it; no mark while an
 * answer waits for a person to mark it.
 */
final readonly class ItemResult
{
    /**
     * @param list<Step> $steps
     */
    public function __construct(
        public int $position,
        public string $question,
        public int $version,
        public ?Decimal $mark,
        public Decimal $maximum,
        public array $steps,
        public bool $answered,
    ) {
    }

    public function isPending(): bool
    {
        return !$this->mark instanceof Decimal;
    }
}
