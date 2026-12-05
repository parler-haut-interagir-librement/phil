<?php

declare(strict_types=1);

namespace Phil\SuggestedEdits\Tests\Unit\Fixture;

use Phil\SuggestedEdits\Contract\SuggestionPolicyInterface;
use Phil\SuggestedEdits\Suggestion;
use Phil\SuggestedEdits\Target;

/**
 * Lets the members listed suggest, and the reviewers listed review, the subjects refused aside; counts the questions.
 */
final class ListPolicy implements SuggestionPolicyInterface
{
    public int $reviewQuestions = 0;

    /**
     * @param list<string> $suggesters
     * @param list<string> $reviewers
     * @param list<string> $refusedSubjects subjects nobody reviews
     */
    public function __construct(
        private readonly array $suggesters = ['alice', 'bob', 'carol'],
        private readonly array $reviewers = ['rita', 'bob'],
        private readonly array $refusedSubjects = [],
    ) {
    }

    public function maySuggest(string $member, Target $target): bool
    {
        return \in_array($member, $this->suggesters, true);
    }

    public function mayReview(string $member, Suggestion $suggestion): bool
    {
        ++$this->reviewQuestions;

        return \in_array($member, $this->reviewers, true) && !\in_array($suggestion->target->subject, $this->refusedSubjects, true);
    }
}
