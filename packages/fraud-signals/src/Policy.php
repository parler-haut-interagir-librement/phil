<?php

declare(strict_types=1);

namespace Phil\FraudSignals;

use Phil\FraudSignals\Exception\InvalidConfiguration;

/**
 * How a score becomes a decision, and what is only observed.
 *
 * A score of `review` or more gives `Decision::Review`, of `hold` or more `Decision::Hold`. With `observe`, every
 * signal counts and reports as usual, but the decision stays `Decision::Accept`: the rules run and note before they
 * hold anything. `observing` names the signals observed one by one, while the others decide, to try a new signal or a
 * new list without holding anyone.
 */
final readonly class Policy
{
    /**
     * @param list<string> $observing
     */
    private function __construct(public int $review, public int $hold, public bool $observe, public array $observing)
    {
    }

    /**
     * @param int          $review    the score from which a submission is reviewed, 1 to 100
     * @param int          $hold      the score from which a submission is held, from `review` to 100
     * @param bool         $observe   whether every signal is observed: the decision stays `Accept`
     * @param list<string> $observing the names of the signals observed while the others decide
     *
     * @throws InvalidConfiguration when a score is out of its bounds
     */
    public static function of(int $review = 30, int $hold = 70, bool $observe = false, array $observing = []): self
    {
        Weight::check($review, 1, 100, 'review score');
        Weight::check($hold, $review, 100, 'hold score');

        return new self($review, $hold, $observe, array_values(array_unique($observing)));
    }

    /**
     * The decision a score gives, observation aside.
     */
    public function decisionFor(int $score): Decision
    {
        return match (true) {
            $score >= $this->hold => Decision::Hold,
            $score >= $this->review => Decision::Review,
            default => Decision::Accept,
        };
    }

    /**
     * Whether the signal of that name is observed rather than counted.
     */
    public function observes(string $signal): bool
    {
        return $this->observe || \in_array($signal, $this->observing, true);
    }
}
