<?php

declare(strict_types=1);

namespace Phil\Assessment\Score;

/**
 * What a question gives an answer: a share of its points with the steps that explain it, or nothing yet when a person
 * marks the answer by hand.
 */
final readonly class Credit
{
    /**
     * @param list<Step> $steps
     */
    private function __construct(
        public ?Fraction $share,
        public array $steps,
    ) {
    }

    /**
     * @param list<Step> $steps
     */
    public static function of(Fraction $share, array $steps): self
    {
        return new self($share, $steps);
    }

    /**
     * @param list<Step> $steps
     */
    public static function full(array $steps): self
    {
        return new self(Fraction::one(), $steps);
    }

    /**
     * @param list<Step> $steps
     */
    public static function none(array $steps): self
    {
        return new self(Fraction::zero(), $steps);
    }

    public static function pending(): self
    {
        return new self(null, [new Step('manual.pending')]);
    }

    public function isPending(): bool
    {
        return !$this->share instanceof Fraction;
    }

    public function isFull(): bool
    {
        return $this->share instanceof Fraction && $this->share->isOne();
    }
}
