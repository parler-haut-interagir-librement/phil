<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application;

use Phil\Assessment\Attempt\Attempt;

/**
 * What sending answers did: the attempt as kept, and the reason each answer refused was refused, by position.
 */
final readonly class AnswerOutcome
{
    /**
     * @param array<int, string> $refused
     */
    public function __construct(
        public Attempt $attempt,
        public array $refused,
    ) {
    }
}
