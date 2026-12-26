<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Value;

use Phil\SearchQuery\Exception\InvalidClause;

/**
 * The numbers from one to another, both included unless `minExcluded` or `maxExcluded` says otherwise. One number is a
 * range that starts and ends with it.
 */
final readonly class NumberRange implements FilterValue
{
    public const int MAX = 999_999_999_999_999;

    private function __construct(
        public int|float|null $min,
        public int|float|null $max,
        public bool $minExcluded = false,
        public bool $maxExcluded = false,
    ) {
        self::check($min);
        self::check($max);

        if (null !== $min && null !== $max && $min > $max) {
            throw InvalidClause::because('A range of numbers ends after it starts.');
        }
    }

    public static function exactly(int|float $number): self
    {
        return new self($number, $number);
    }

    public static function between(int|float $min, int|float $max): self
    {
        return new self($min, $max);
    }

    public static function atLeast(int|float $min): self
    {
        return new self($min, null);
    }

    public static function moreThan(int|float $min): self
    {
        return new self($min, null, minExcluded: true);
    }

    public static function atMost(int|float $max): self
    {
        return new self(null, $max);
    }

    public static function lessThan(int|float $max): self
    {
        return new self(null, $max, maxExcluded: true);
    }

    public function contains(int|float $number): bool
    {
        $afterMin = null === $this->min || $number > $this->min || (!$this->minExcluded && $number >= $this->min);
        $beforeMax = null === $this->max || $number < $this->max || (!$this->maxExcluded && $number <= $this->max);

        return $afterMin && $beforeMax;
    }

    public function write(): string
    {
        return match (true) {
            null === $this->min => ($this->maxExcluded ? '<' : '<=').self::decimal($this->max ?? 0),
            null === $this->max => ($this->minExcluded ? '>' : '>=').self::decimal($this->min),
            $this->min >= $this->max => self::decimal($this->min),
            default => self::decimal($this->min).'..'.self::decimal($this->max),
        };
    }

    private static function check(int|float|null $number): void
    {
        if (null !== $number && !self::isWritable($number)) {
            throw InvalidClause::because('A number has at most 15 digits before the point and 6 after it.');
        }
    }

    /**
     * Whether a number can be written, and read back the same. A decimal one may be rounded up to 16 digits.
     *
     * @internal
     */
    public static function isWritable(int|float $number): bool
    {
        return abs($number) < self::MAX + 1 && (float) self::decimal($number) === (float) $number;
    }

    /**
     * The shortest decimal writing that reads back as the number, never with an exponent.
     */
    private static function decimal(int|float $number): string
    {
        if (\is_int($number)) {
            return (string) $number;
        }

        for ($decimals = 0; $decimals < 6; ++$decimals) {
            $written = \sprintf('%.*F', $decimals, $number);

            if ((float) $written === $number) {
                return $written;
            }
        }

        return \sprintf('%.6F', $number);
    }
}
