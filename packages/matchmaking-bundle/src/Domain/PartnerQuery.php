<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use Phil\Listings\Criteria;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;

/**
 * What a searcher wants: the criteria a listing must meet, where they are ready to meet, and how many partners to
 * show at most.
 */
final readonly class PartnerQuery
{
    public const int MAX_RESULTS = 100;

    public const int DEFAULT_RESULTS = 20;

    /**
     * @throws InvalidQuery when the number of results is out of bounds
     */
    public function __construct(
        public Criteria $wanted,
        public PlacePreference $place,
        public int $limit = self::DEFAULT_RESULTS,
    ) {
        if ($limit < 1 || $limit > self::MAX_RESULTS) {
            throw InvalidQuery::because(\sprintf('A search shows 1 to %d partners; %d is out of bounds.', self::MAX_RESULTS, $limit));
        }
    }
}
