<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

/**
 * The options of one version of a question as the stronger and the weaker groups chose them: each option in the order
 * the author wrote them, with its text and whether it is right, and the attempts of each group that left the question
 * unanswered. Both groups have `$group` attempts.
 */
final readonly class DistractorTable
{
    /**
     * @param list<ChoiceCount> $choices
     */
    public function __construct(
        public string $question,
        public int $version,
        public int $attempts,
        public int $group,
        public array $choices,
        public int $upperOmitted,
        public int $lowerOmitted,
    ) {
    }

    /**
     * @return list<ChoiceCount>
     */
    public function toReview(): array
    {
        return array_values(array_filter($this->choices, static fn (ChoiceCount $count): bool => $count->deservesReview()));
    }
}
