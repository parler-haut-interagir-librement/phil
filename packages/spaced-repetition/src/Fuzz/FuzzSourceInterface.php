<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Fuzz;

/**
 * Where the spread of an interval comes from, so that cards learned together do not all fall due on the same day.
 *
 * An implementation keeps no state between calls: the scheduler stays safe in a long-running worker, and replaying a
 * card's reviews gives back the same card.
 */
interface FuzzSourceInterface
{
    /**
     * A fraction in [0, 1) for the review number `$reps` of the card `$cardId`.
     */
    public function fraction(string $cardId, int $reps): float;
}
