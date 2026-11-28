<?php

declare(strict_types=1);

namespace Phil\PeerReview\Event;

/**
 * Reviewers were allocated to the submissions of an activity, at random or by hand: a listener may tell each reviewer
 * what awaits them.
 */
final readonly class ReviewersAllocated
{
    /**
     * @param list<string> $reviewers the reviewers who received work, once each
     */
    public function __construct(
        public string $activity,
        public array $reviewers,
        public int $allocations,
    ) {
    }
}
