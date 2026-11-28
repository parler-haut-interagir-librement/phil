<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

use Phil\SpacedRepetition\Exception\InvalidInput;

/**
 * What tunes the scheduler: the twenty-one weights of FSRS-6, the retention a learner aims for, the longest interval,
 * the learning and relearning steps, and whether intervals are spread and same-day reviews modelled.
 *
 * The default weights are the published FSRS-6 defaults, fit for a learner nobody has optimised for yet. Weights from an
 * optimiser trained on a learner's own review logs replace them; a nineteen-weight FSRS-5 vector is read as FSRS-6
 * with no short-term stability exponent (w19 = 0) and the FSRS-5 decay (w20 = 0.5).
 */
final readonly class Parameters
{
    /** The published FSRS-6 default weights. */
    public const array DEFAULT_WEIGHTS = [
        0.212, 1.2931, 2.3065, 8.2956, 6.4133, 0.8334, 3.0194, 0.001, 1.8722, 0.1666, 0.796,
        1.4835, 0.0614, 0.2629, 1.6483, 0.6014, 1.8729, 0.5425, 0.0912, 0.0658, 0.1542,
    ];

    /** The bounds of each weight, inclusive: what an optimiser produces, and what keeps every formula finite. */
    public const array WEIGHT_BOUNDS = [
        [0.001, 100.0], [0.001, 100.0], [0.001, 100.0], [0.001, 100.0], [1.0, 10.0], [0.001, 4.0], [0.001, 4.0],
        [0.001, 0.75], [0.0, 4.5], [0.0, 0.8], [0.001, 3.5], [0.001, 5.0], [0.001, 0.25], [0.001, 0.9], [0.0, 4.0],
        [0.0, 1.0], [1.0, 6.0], [0.0, 2.0], [0.0, 2.0], [0.0, 0.8], [0.1, 0.8],
    ];

    public const float MIN_RETENTION = 0.7;

    public const float MAX_RETENTION = 0.99;

    /** A hundred years. */
    public const int MAX_INTERVAL = 36_500;

    public const int MAX_STEPS = 10;

    /** A step lasts less than a day: a card on a schedule in days is in review. */
    public const int MAX_STEP_SECONDS = 86_399;

    /** @var list<float> */
    public array $weights;

    /** @var list<int> */
    public array $learningSteps;

    /** @var list<int> */
    public array $relearningSteps;

    /**
     * @param list<float>|null $weights          21 FSRS-6 weights or 19 FSRS-5 weights; the defaults when null
     * @param float            $desiredRetention the probability of recall at which a card falls due, from 0.7 to 0.99
     * @param int              $maximumInterval  the longest interval, in days, from 1 to 36,500
     * @param list<int>        $learningSteps    the waits of a new card before its first interval, in seconds
     * @param list<int>        $relearningSteps  the waits of a forgotten card before its next interval, in seconds
     * @param bool             $enableFuzz       whether intervals of three days or more are spread around their value
     * @param bool             $enableShortTerm  whether a review on the day of the previous one uses the same-day formula
     */
    public function __construct(
        ?array $weights = null,
        public float $desiredRetention = 0.9,
        public int $maximumInterval = self::MAX_INTERVAL,
        array $learningSteps = [60, 600],
        array $relearningSteps = [600],
        public bool $enableFuzz = true,
        public bool $enableShortTerm = true,
    ) {
        $this->weights = $this->checkWeights($weights ?? self::DEFAULT_WEIGHTS);

        if (!($desiredRetention >= self::MIN_RETENTION) || !($desiredRetention <= self::MAX_RETENTION)) {
            throw InvalidInput::because(\sprintf('The desired retention is between %s and %s.', self::MIN_RETENTION, self::MAX_RETENTION));
        }

        if ($maximumInterval < 1 || $maximumInterval > self::MAX_INTERVAL) {
            throw InvalidInput::because(\sprintf('The maximum interval is between 1 and %d days.', self::MAX_INTERVAL));
        }

        $this->learningSteps = $this->checkSteps($learningSteps, 'learning');
        $this->relearningSteps = $this->checkSteps($relearningSteps, 'relearning');
    }

    /**
     * @param array<mixed> $weights
     *
     * @return list<float>
     */
    private function checkWeights(array $weights): array
    {
        if (!array_is_list($weights)) {
            throw InvalidInput::because('The weights are a list.');
        }

        if (19 === \count($weights)) {
            $weights = [...$weights, 0.0, 0.5];
        }

        if (21 !== \count($weights)) {
            throw InvalidInput::because('The weights are 21 FSRS-6 weights or 19 FSRS-5 weights.');
        }

        $checked = [];

        foreach ($weights as $index => $weight) {
            if (!\is_int($weight) && !\is_float($weight)) {
                throw InvalidInput::because(\sprintf('The weight w%d is a number.', $index));
            }

            [$min, $max] = self::WEIGHT_BOUNDS[$index];

            if (!($weight >= $min) || !($weight <= $max)) {
                throw InvalidInput::because(\sprintf('The weight w%d is between %s and %s.', $index, $min, $max));
            }

            $checked[] = (float) $weight;
        }

        return $checked;
    }

    /**
     * @param array<mixed> $steps
     *
     * @return list<int>
     */
    private function checkSteps(array $steps, string $kind): array
    {
        if (!array_is_list($steps) || \count($steps) > self::MAX_STEPS) {
            throw InvalidInput::because(\sprintf('The %s steps are a list of at most %d durations.', $kind, self::MAX_STEPS));
        }

        foreach ($steps as $step) {
            if (!\is_int($step) || $step < 1 || $step > self::MAX_STEP_SECONDS) {
                throw InvalidInput::because(\sprintf('A %s step lasts from 1 to %d seconds.', $kind, self::MAX_STEP_SECONDS));
            }
        }

        return $steps;
    }
}
