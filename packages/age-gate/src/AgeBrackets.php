<?php

declare(strict_types=1);

namespace Phil\AgeGate;

use Phil\AgeGate\Exception\InvalidAgeBracket;
use Phil\AgeGate\Exception\InvalidAgeSignal;

/**
 * The brackets a site offers, contiguous from 0 years to no limit, cut at its thresholds. The same list is shown
 * whatever the content asks, so that the form never tells which answer opens it.
 */
final readonly class AgeBrackets
{
    /** @var non-empty-list<AgeBracket> */
    public array $brackets;

    /** @var non-empty-list<int> */
    public array $thresholds;

    /**
     * @throws InvalidAgeBracket when the thresholds are not increasing ages from 1 to 150
     */
    public function __construct(int $threshold, int ...$thresholds)
    {
        $thresholds = [$threshold, ...array_values($thresholds)];
        $brackets = [];
        $minimum = 0;

        foreach ($thresholds as $next) {
            if ($next <= $minimum || $next > AgeBracket::MAX_AGE) {
                throw InvalidAgeBracket::thresholdsNotIncreasing();
            }
            $brackets[] = AgeBracket::between($minimum, $next - 1);
            $minimum = $next;
        }
        $brackets[] = AgeBracket::between($minimum, null);

        $this->thresholds = $thresholds;
        $this->brackets = $brackets;
    }

    /**
     * Under 14, 14 to 17, 18 and over: the age of consent and the age of majority in Quebec.
     */
    public static function quebec(): self
    {
        return new self(14, 18);
    }

    /**
     * The bracket a visitor answered, by its key.
     *
     * @throws InvalidAgeSignal when the answer is not one of the brackets offered
     */
    public function choose(string $key): AgeBracket
    {
        foreach ($this->brackets as $bracket) {
            if ($bracket->key() === $key) {
                return $bracket;
            }
        }

        throw InvalidAgeSignal::notOffered();
    }

    /**
     * Whether every bracket lies wholly on one side of `$age`.
     */
    public function separates(int $age): bool
    {
        return 0 === $age || \in_array($age, $this->thresholds, true);
    }
}
