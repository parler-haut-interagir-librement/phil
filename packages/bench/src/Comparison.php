<?php

declare(strict_types=1);

namespace Phil\Bench;

use Phil\Bench\Exception\InvalidSetting;

/**
 * A series against its baseline. A change of the times counts when the Mann-Whitney test tells it from the noise, and
 * when it is above the tolerance: a machine that warmed up in between moves every time by a few percent.
 */
final readonly class Comparison
{
    public const float DEFAULT_TOLERANCE = 5.0;

    /** The probability of a false alarm accepted for each subject. */
    public const float SIGNIFICANCE = 0.05;

    /** The change of the mode, in percent of the one of the baseline. */
    public float $change;

    public float $pValue;

    public Verdict $verdict;

    /**
     * @param float $tolerance the change of the mode, in percent, that is not one
     */
    public function __construct(public Series $baseline, public Series $current, float $tolerance = self::DEFAULT_TOLERANCE)
    {
        InvalidSetting::unlessAtLeast(0, $tolerance, 'The tolerance');

        $before = $baseline->mode();
        $this->change = 0.0 === $before ? 0.0 : 100 * ($current->mode() - $before) / $before;
        $this->pValue = MannWhitney::pValue($baseline->times(), $current->times());
        $this->verdict = match (true) {
            MannWhitney::lowestPValue(\count($baseline->measurements), \count($current->measurements)) > self::SIGNIFICANCE => Verdict::TooFew,
            $this->pValue > self::SIGNIFICANCE => Verdict::Same,
            $this->change > $tolerance => Verdict::Slower,
            $this->change < -$tolerance => Verdict::Faster,
            default => Verdict::Same,
        };
    }

    /**
     * Whether a call sends more SQL queries than before: a count has no noise, one more is a change.
     */
    public function sendsMoreQueries(): bool
    {
        return null !== $this->baseline->queries() && $this->current->queries() > $this->baseline->queries();
    }

    public function isRegression(): bool
    {
        return Verdict::Slower === $this->verdict || $this->sendsMoreQueries();
    }
}
