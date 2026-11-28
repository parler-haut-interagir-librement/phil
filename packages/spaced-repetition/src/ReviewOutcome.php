<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

/**
 * What a review gives: the card on its new schedule and the log of the review.
 */
final readonly class ReviewOutcome
{
    public function __construct(
        public Card $card,
        public ReviewLog $log,
    ) {
    }

    /**
     * The wait until the card falls due, in seconds: what a button shows as « 10 min » or « 3 days ».
     */
    public function waitSeconds(): int
    {
        return $this->card->due->getTimestamp() - $this->log->reviewedAt->getTimestamp();
    }
}
