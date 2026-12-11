<?php

declare(strict_types=1);

namespace Phil\Assessment\Definition;

use Phil\Assessment\Exception\InvalidQuestion;
use Phil\Assessment\Score\Decimal;

/**
 * How an assessment marks: deferred, every answer marked at the end, with certainty-based marking if asked; or
 * interactive, 1 to 10 tries per question, each try after the first costing a share of its points, from 0 to 1.
 */
final readonly class Behaviour
{
    public const int MAX_TRIES = 10;

    public Decimal $penalty;

    private function __construct(
        public BehaviourMode $mode,
        public int $maxTries,
        Decimal $penalty,
        public bool $certainty,
    ) {
        if (BehaviourMode::Interactive === $mode && ($maxTries < 1 || $maxTries > self::MAX_TRIES)) {
            throw InvalidQuestion::because(\sprintf('An interactive assessment allows 1 to %d tries per question.', self::MAX_TRIES));
        }

        if ($penalty->isNegative() || $penalty->isGreaterThan(Decimal::fromInt(1))) {
            throw InvalidQuestion::because('The penalty of a try is a share of the points from 0 to 1.');
        }

        $this->penalty = $penalty;
    }

    public static function deferred(bool $certainty = false): self
    {
        return new self(BehaviourMode::Deferred, 1, Decimal::zero(), $certainty);
    }

    public static function interactive(int $maxTries = 3, ?Decimal $penalty = null): self
    {
        return new self(BehaviourMode::Interactive, $maxTries, $penalty ?? Decimal::zero(), false);
    }

    public function isInteractive(): bool
    {
        return BehaviourMode::Interactive === $this->mode;
    }

    /**
     * The tries a person has for each question, with the extra tries of their accommodation.
     */
    public function triesFor(?Accommodation $accommodation): int
    {
        return $this->isInteractive() ? $this->maxTries + ($accommodation->extraTries ?? 0) : 1;
    }

    /**
     * The factor of the highest mark of a question: 3 with certainty-based marking, 1 otherwise.
     */
    public function maximumFactor(): int
    {
        return $this->certainty ? Certainty::High->rightFactor() : 1;
    }
}
