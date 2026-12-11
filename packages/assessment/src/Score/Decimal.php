<?php

declare(strict_types=1);

namespace Phil\Assessment\Score;

use Phil\Assessment\Exception\InvalidDecimal;

/**
 * An exact decimal number of points, a tolerance or a penalty: never a float. It is held as a whole number of
 * millionths, read from text of at most 9 digits before the point and 6 after it, and every product or quotient is
 * rounded half away from zero to the millionth, the one rounding the library makes, which the explanation of a mark
 * names.
 */
final readonly class Decimal
{
    public const int SCALE = 6;

    private const int ONE = 1_000_000;

    private function __construct(
        public int $millionths,
    ) {
    }

    /**
     * @throws InvalidDecimal when the text is not a decimal within the bounds
     */
    public static function of(string $text): self
    {
        if (1 !== preg_match('/^([+-])?(\d{1,9})(?:\.(\d{1,6}))?$/D', $text, $parts)) {
            throw InvalidDecimal::notADecimal($text);
        }

        $units = (int) $parts[2] * self::ONE + (int) str_pad($parts[3] ?? '', self::SCALE, '0');

        return new self('-' === $parts[1] ? -$units : $units);
    }

    public static function fromInt(int $value): self
    {
        if (abs($value) > 999_999_999) {
            throw InvalidDecimal::overflow();
        }

        return new self($value * self::ONE);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * The share as a decimal, rounded to the millionth.
     */
    public static function fromFraction(Fraction $fraction): self
    {
        return new self(self::divide($fraction->numerator * self::ONE, $fraction->denominator));
    }

    public function plus(self $other): self
    {
        return new self($this->checked($this->millionths + $other->millionths));
    }

    public function minus(self $other): self
    {
        return new self($this->checked($this->millionths - $other->millionths));
    }

    /**
     * This number times a share, rounded half away from zero to the millionth.
     */
    public function times(Fraction $fraction): self
    {
        return $this->timesRatio($fraction->numerator, $fraction->denominator);
    }

    /**
     * This number times a ratio that may be negative, such as a share weighed by the factors of certainty, rounded once,
     * half away from zero, to the millionth.
     *
     * @throws InvalidDecimal when the denominator is not positive
     */
    public function timesRatio(int $numerator, int $denominator): self
    {
        if ($denominator < 1) {
            throw InvalidDecimal::divisionByZero();
        }

        return new self(self::divide($this->multiply($this->millionths, $numerator), $denominator));
    }

    /**
     * This number times a whole number, such as a factor of certainty.
     */
    public function timesInt(int $factor): self
    {
        return new self($this->multiply($this->millionths, $factor));
    }

    /**
     * This number times another, rounded half away from zero to the millionth.
     */
    public function timesDecimal(self $other): self
    {
        return new self(self::divide($this->multiply($this->millionths, $other->millionths), self::ONE));
    }

    /**
     * This number divided by a whole number, rounded half away from zero to the millionth.
     *
     * @throws InvalidDecimal when the divisor is zero
     */
    public function dividedBy(int $divisor): self
    {
        if (0 === $divisor) {
            throw InvalidDecimal::divisionByZero();
        }

        return new self(self::divide($this->millionths * ($divisor <=> 0), abs($divisor)));
    }

    /**
     * The ratio of this number to another, rounded half away from zero to the millionth: a mark out of its maximum.
     *
     * @throws InvalidDecimal when the other is zero
     */
    public function ratio(self $other): self
    {
        if (0 === $other->millionths) {
            throw InvalidDecimal::divisionByZero();
        }

        $quotient = self::divide($this->multiply(abs($this->millionths), self::ONE), abs($other->millionths));

        return new self($quotient * ($this->millionths <=> 0) * ($other->millionths <=> 0));
    }

    /**
     * This number rounded half away from zero to a number of places from 0 to 6.
     *
     * @throws InvalidDecimal when the places are out of range
     */
    public function round(int $places): self
    {
        if ($places < 0 || $places > self::SCALE) {
            throw InvalidDecimal::places($places);
        }

        $step = 10 ** (self::SCALE - $places);
        $rounded = self::divide(abs($this->millionths), $step) * $step;

        return new self($rounded * ($this->millionths <=> 0));
    }

    public function compare(self $other): int
    {
        return $this->millionths <=> $other->millionths;
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->millionths > $other->millionths;
    }

    public function isLessThan(self $other): bool
    {
        return $this->millionths < $other->millionths;
    }

    public function equals(self $other): bool
    {
        return $this->millionths === $other->millionths;
    }

    public function isZero(): bool
    {
        return 0 === $this->millionths;
    }

    public function isNegative(): bool
    {
        return $this->millionths < 0;
    }

    public function abs(): self
    {
        return new self(abs($this->millionths));
    }

    public function max(self $other): self
    {
        return $other->millionths > $this->millionths ? $other : $this;
    }

    /**
     * The shortest text of the number: "2", "1.5", "-0.25".
     */
    public function toString(): string
    {
        $units = abs($this->millionths);
        $fraction = rtrim(str_pad((string) ($units % self::ONE), self::SCALE, '0', \STR_PAD_LEFT), '0');

        return ($this->millionths < 0 ? '-' : '').intdiv($units, self::ONE).('' === $fraction ? '' : '.'.$fraction);
    }

    /**
     * A whole number divided by a positive one, rounded half away from zero.
     */
    private static function divide(int $dividend, int $divisor): int
    {
        $quotient = intdiv($dividend, $divisor);
        $remainder = abs($dividend % $divisor);

        if (2 * $remainder >= $divisor) {
            $quotient += $dividend <=> 0;
        }

        return $quotient;
    }

    private function multiply(int $a, int $b): int
    {
        if (0 !== $b && abs($a) > intdiv(\PHP_INT_MAX, abs($b))) {
            throw InvalidDecimal::overflow();
        }

        return $a * $b;
    }

    private function checked(int|float $sum): int
    {
        if (!\is_int($sum)) {
            throw InvalidDecimal::overflow();
        }

        return $sum;
    }
}
