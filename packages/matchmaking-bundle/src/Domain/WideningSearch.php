<?php

declare(strict_types=1);

namespace Phil\MatchmakingBundle\Domain;

use DateTimeImmutable;
use Phil\MatchmakingBundle\Domain\Exception\InvalidQuery;

/**
 * A search that widens the longer its searcher waits — the same area first, then the region, then online —: each
 * step runs once its wait has passed, and adds the partners the narrower ones did not find.
 */
final readonly class WideningSearch
{
    public const int MAX_STEPS = 5;

    /** @var non-empty-list<WideningStep> */
    public array $steps;

    /**
     * @throws InvalidQuery when there are no steps, too many, or a step waits less than the one before it, or the
     *                      number of results is out of bounds
     */
    public function __construct(
        public DateTimeImmutable $waitingSince,
        public int $limit,
        WideningStep ...$steps,
    ) {
        if ($limit < 1 || $limit > PartnerQuery::MAX_RESULTS) {
            throw InvalidQuery::because(\sprintf('A search shows 1 to %d partners; %d is out of bounds.', PartnerQuery::MAX_RESULTS, $limit));
        }

        if ([] === $steps || \count($steps) > self::MAX_STEPS) {
            throw InvalidQuery::because(\sprintf('A widening search has 1 to %d steps; %d is out of bounds.', self::MAX_STEPS, \count($steps)));
        }

        $steps = array_values($steps);

        foreach ($steps as $index => $step) {
            if ($index > 0 && $step->afterMinutes < $steps[$index - 1]->afterMinutes) {
                throw InvalidQuery::because('Each step of a widening search waits at least as long as the one before it.');
            }
        }

        $this->steps = $steps;
    }

    /**
     * The steps whose wait has passed at the instant, narrowest first.
     *
     * @return list<WideningStep>
     */
    public function stepsAt(DateTimeImmutable $at): array
    {
        $elapsed = intdiv($at->getTimestamp() - $this->waitingSince->getTimestamp(), 60);

        return array_values(array_filter($this->steps, static fn (WideningStep $step): bool => $step->afterMinutes <= $elapsed));
    }
}
