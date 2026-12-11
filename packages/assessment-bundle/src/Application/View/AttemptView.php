<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application\View;

use Phil\Assessment\Attempt\Attempt;
use Phil\Assessment\Grading\AttemptResult;

/**
 * An attempt as a screen shows it: its questions, the seconds left by the server's clock, its behaviour, and its result
 * once it ended.
 */
final readonly class AttemptView
{
    /**
     * @param list<ItemView> $items
     */
    public function __construct(
        public Attempt $attempt,
        public string $title,
        public array $items,
        public ?int $secondsLeft,
        public ?AttemptResult $result,
    ) {
    }

    public function isInteractive(): bool
    {
        return $this->attempt->behaviour->isInteractive();
    }

    public function isEnded(): bool
    {
        return $this->attempt->isEnded();
    }
}
