<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition;

/**
 * The formulas of FSRS-6, the Free Spaced Repetition Scheduler, from its published description: the probability of
 * recall after some days, the interval that reaches a retention, and how stability and difficulty move after a review.
 *
 * Pure functions of the weights: no clock, no state, the same answers on every server.
 */
final readonly class Fsrs
{
    public const float MIN_STABILITY = 0.001;

    public const float MAX_STABILITY = 36_500.0;

    public const float MIN_DIFFICULTY = 1.0;

    public const float MAX_DIFFICULTY = 10.0;

    /** @var list<float> */
    private array $w;

    private float $decay;

    private float $factor;

    /** e^w8, the scale of every recall. */
    private float $recallScale;

    /** The mean the difficulty reverts to: w7 times the initial difficulty of an easy first answer. */
    private float $reversion;

    /** The same-day bound of a lapse: e^(w17 · w18). */
    private float $lapseBound;

    public function __construct(Parameters $parameters = new Parameters())
    {
        $this->w = $parameters->weights;
        $this->decay = -$this->w[20];
        // Chosen so that the probability of recall after `stability` days is exactly 90 %.
        $this->factor = 0.9 ** (1 / $this->decay) - 1;
        $this->recallScale = exp($this->w[8]);
        $this->reversion = $this->w[7] * $this->rawInitialDifficulty(Rating::Easy);
        $this->lapseBound = exp($this->w[17] * $this->w[18]);
    }

    /**
     * The probability of recall `$elapsedDays` days after the last review: (1 + factor · t / S) ^ decay.
     */
    public function retrievability(float $elapsedDays, float $stability): float
    {
        return (1 + $this->factor * max(0.0, $elapsedDays) / $stability) ** $this->decay;
    }

    /**
     * The days after which the probability of recall falls to `$retention`, unrounded: S / factor · (r ^ (1 / decay) − 1).
     */
    public function interval(float $stability, float $retention): float
    {
        return $stability / $this->factor * ($retention ** (1 / $this->decay) - 1);
    }

    /**
     * The stability after the first review: the weight of the rating, w0 to w3.
     */
    public function initialStability(Rating $rating): float
    {
        return max(self::MIN_STABILITY, $this->w[$rating->value - 1]);
    }

    /**
     * The difficulty after the first review: w4 − e^(w5 · (G − 1)) + 1, between 1 and 10.
     */
    public function initialDifficulty(Rating $rating): float
    {
        return $this->clampDifficulty($this->rawInitialDifficulty($rating));
    }

    /**
     * The difficulty after a later review: moved by −w6 · (G − 3), damped as it nears 10, then pulled by w7 toward the
     * initial difficulty of an easy first answer.
     */
    public function nextDifficulty(float $difficulty, Rating $rating): float
    {
        $moved = $difficulty - $this->w[6] * ($rating->value - 3) * (10 - $difficulty) / 9;

        return $this->clampDifficulty($this->reversion + (1 - $this->w[7]) * $moved);
    }

    /**
     * The stability after a recall (Hard, Good or Easy), from the stability, difficulty and probability of recall at the
     * moment of the review: S · (1 + e^w8 · (11 − D) · S^−w9 · (e^(w10 · (1 − R)) − 1) · hard · easy).
     */
    public function recallStability(float $difficulty, float $stability, float $retrievability, Rating $rating): float
    {
        $hard = Rating::Hard === $rating ? $this->w[15] : 1.0;
        $easy = Rating::Easy === $rating ? $this->w[16] : 1.0;
        $growth = $this->recallScale * (11 - $difficulty) * $stability ** -$this->w[9]
            * (exp($this->w[10] * (1 - $retrievability)) - 1) * $hard * $easy;

        return $this->clampStability($stability * (1 + $growth));
    }

    /**
     * The stability after a lapse: w11 · D^−w12 · ((S + 1)^w13 − 1) · e^(w14 · (1 − R)), never above what a same-day
     * Again would leave.
     */
    public function forgetStability(float $difficulty, float $stability, float $retrievability): float
    {
        $longTerm = $this->w[11] * $difficulty ** -$this->w[12] * (($stability + 1) ** $this->w[13] - 1)
            * exp($this->w[14] * (1 - $retrievability));
        $shortTerm = $stability / $this->lapseBound;

        return $this->clampStability(min($longTerm, $shortTerm));
    }

    /**
     * The stability after a review on the day of the previous one: S · e^(w17 · (G − 3 + w18)) · S^−w19, never lower than
     * S for a Good or Easy answer.
     */
    public function shortTermStability(float $stability, Rating $rating): float
    {
        $increase = exp($this->w[17] * ($rating->value - 3 + $this->w[18])) * $stability ** -$this->w[19];

        if ($rating->value >= Rating::Good->value) {
            $increase = max(1.0, $increase);
        }

        return $this->clampStability($stability * $increase);
    }

    /**
     * The memory after a review: the first one when `$memory` is null, a same-day one when `$sameDay`, a later one
     * otherwise, `$elapsedDays` after the previous review.
     */
    public function next(?Memory $memory, float $elapsedDays, Rating $rating, bool $sameDay = false): Memory
    {
        if (!$memory instanceof Memory) {
            return new Memory($this->initialStability($rating), $this->initialDifficulty($rating));
        }

        if ($sameDay) {
            $stability = $this->shortTermStability($memory->stability, $rating);
        } else {
            $retrievability = $this->retrievability($elapsedDays, $memory->stability);
            $stability = Rating::Again === $rating
                ? $this->forgetStability($memory->difficulty, $memory->stability, $retrievability)
                : $this->recallStability($memory->difficulty, $memory->stability, $retrievability, $rating);
        }

        return new Memory($stability, $this->nextDifficulty($memory->difficulty, $rating));
    }

    private function rawInitialDifficulty(Rating $rating): float
    {
        return $this->w[4] - exp($this->w[5] * ($rating->value - 1)) + 1;
    }

    private function clampDifficulty(float $difficulty): float
    {
        return min(self::MAX_DIFFICULTY, max(self::MIN_DIFFICULTY, $difficulty));
    }

    private function clampStability(float $stability): float
    {
        return min(self::MAX_STABILITY, max(self::MIN_STABILITY, $stability));
    }
}
