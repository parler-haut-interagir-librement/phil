<?php

declare(strict_types=1);

namespace Phil\ProposalReview\Event;

/**
 * An author corrected a proposal: its new revision is back in the review queue. It names it only; a listener reads the
 * rest from the store.
 */
final readonly class ProposalRevised
{
    public function __construct(
        public string $campaign,
        public string $proposal,
        public int $revision,
    ) {
    }
}
