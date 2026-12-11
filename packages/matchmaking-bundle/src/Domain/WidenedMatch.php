<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

/**
 * A partner a widening search found, with the step that found it: 0 for the narrowest, so that a page may say a
 * partner is further away.
 */
final readonly class WidenedMatch
{
    public function __construct(
        public int $step,
        public PartnerMatch $match,
    ) {
    }
}
