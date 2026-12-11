<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;

/**
 * One step of a widening search: the query it runs once the searcher has waited the given minutes.
 */
final readonly class WideningStep
{
    /** A week: past it, a search that still widens is one nobody looks at. */
    public const int MAX_WAIT_MINUTES = 10_080;

    /**
     * @throws InvalidQuery when the wait is out of bounds
     */
    public function __construct(
        public PartnerQuery $query,
        public int $afterMinutes = 0,
    ) {
        if ($afterMinutes < 0 || $afterMinutes > self::MAX_WAIT_MINUTES) {
            throw InvalidQuery::because(\sprintf('A step of a widening search waits 0 to %d minutes; %d is out of bounds.', self::MAX_WAIT_MINUTES, $afterMinutes));
        }
    }
}
