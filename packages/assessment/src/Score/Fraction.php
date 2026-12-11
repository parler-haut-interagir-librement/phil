<?php

declare(strict_types=1);

namespace Phil\Assessment\Score;

use InvalidArgumentException;

/**
 * An exact share between zero and one, such as the credit of a question answered in part: two of three gaps filled
 * right is 2/3, never 0.666…. It is kept reduced, so that two equal shares have the same terms.
 */
final readonly class Fraction
{
    /** The largest term a fraction keeps: the parts of a question are bounded far below it. */
    public const int MAX_TERM = 1_000_000;

    public int $numerator;

    public int $denominator;

    private function __construct(int $numerator, int $denominator)
    {
        $divisor = $this->gcd($numerator, $denominator);
        $this->numerator = intdiv($numerator, $divisor);
        $this->denominator = intdiv($denominator, $divisor);
    }

    /**
     * @throws InvalidArgumentException when the share is not between zero and one, or its terms are too large
     */
    public static function of(int $numerator, int $denominator): self
    {
        if ($denominator < 1 || $denominator > self::MAX_TERM || $numerator < 0 || $numerator > $denominator) {
            throw new InvalidArgumentException(\sprintf('A share is between 0 and 1 with a denominator from 1 to %d, not %d/%d.', self::MAX_TERM, $numerator, $denominator));
        }

        return new self($numerator, $denominator);
    }

    public static function zero(): self
    {
        return new self(0, 1);
    }

    public static function one(): self
    {
        return new self(1, 1);
    }

    /**
     * A share of a hundred, such as the credit of an accepted pattern.
     */
    public static function percent(int $percent): self
    {
        return self::of($percent, 100);
    }

    public function isZero(): bool
    {
        return 0 === $this->numerator;
    }

    public function isOne(): bool
    {
        return $this->numerator === $this->denominator;
    }

    /**
     * Whether this share is larger than the other, compared exactly.
     */
    public function exceeds(self $other): bool
    {
        return $this->numerator * $other->denominator > $other->numerator * $this->denominator;
    }

    /**
     * The share as "n/d", or "0" and "1" for the whole ones.
     */
    public function toString(): string
    {
        return 1 === $this->denominator ? (string) $this->numerator : $this->numerator.'/'.$this->denominator;
    }

    /**
     * Reads what toString() wrote.
     *
     * @throws InvalidArgumentException when the text is not a share
     */
    public static function fromString(string $text): self
    {
        if (1 !== preg_match('/^(?<numerator>\d{1,7})(?:\/(?<denominator>\d{1,7}))?$/D', $text, $parts)) {
            throw new InvalidArgumentException('A share is written "n/d", "0" or "1".');
        }

        return self::of((int) $parts['numerator'], (int) ($parts['denominator'] ?? 1));
    }

    private function gcd(int $a, int $b): int
    {
        while (0 !== $b) {
            [$a, $b] = [$b, $a % $b];
        }

        // The denominator is never zero, nor is their greatest common divisor.
        return $a;
    }
}
