<?php

declare(strict_types=1);

namespace Phil\Assessment\Definition;

use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Question\Identifier;
use Phil\Assessment\Score\Decimal;

/**
 * A question of an assessment, by identifier — the attempt takes its latest version when it starts —, with the points
 * it is worth, more than zero and at most 10,000.
 */
final readonly class AssessmentItem
{
    public function __construct(
        public string $question,
        public Decimal $points,
    ) {
        Identifier::assert($question, 'question');

        if (!$points->isGreaterThan(Decimal::zero()) || $points->isGreaterThan(Decimal::fromInt(10_000))) {
            throw InvalidQuestion::because('A question of an assessment is worth more than 0 and at most 10,000 points.');
        }
    }
}
