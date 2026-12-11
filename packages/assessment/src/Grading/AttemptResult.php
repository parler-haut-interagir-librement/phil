<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

use Phil\Assessment\Attempt\EndReason;
use Phil\Assessment\Score\Decimal;

/**
 * The marks of an attempt: each question's, the total of those marked, the highest total, whether answers wait for a
 * person, and whether it passes — unknown while answers wait or without a pass mark.
 */
final readonly class AttemptResult
{
    /**
     * @param list<ItemResult> $items
     */
    public function __construct(
        public string $attempt,
        public array $items,
        public Decimal $total,
        public Decimal $maximum,
        public bool $pending,
        public ?bool $passed,
        public ?EndReason $endReason,
    ) {
    }
}
