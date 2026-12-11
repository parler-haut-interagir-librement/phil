<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Phil\CurrencyDisplay\Exception\ConversionOutOfRange;
use Phil\CurrencyDisplay\Exception\InvalidRate;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * How many units of one currency a unit of another is worth on a day, according to a source.
 *
 * **An exact ratio, never a float.** `1.3316` is kept as 3329/2500, so that the inverse of a rate is exact and a chain
 * of rates through a reference currency loses nothing before the final rounding. A conversion rounds once, half away
 * from zero, to the precision of the target currency: the result is only shown, never charged, so no "psychological"
 * rounding to .99 is applied.
 */
final readonly class ExchangeRate
{
    /** The digits a decimal rate may count before and after its point, so that its ratio fits a native integer. */
    public const int MAX_DIGITS = 15;

    private function __construct(
        public Currency $from,
        public Currency $to,
        public int $numerator,
        public int $denominator,
        public DateTimeImmutable $observedOn,
        public string $source,
    ) {
    }

    /**
     * A rate as a source publishes it: `1.3316` units of `$to` for one unit of `$from`.
     *
     * @throws InvalidRate when the rate is not a positive decimal or counts more than 15 digits on either side
     */
    public static function ofDecimal(Currency $from, Currency $to, string $rate, DateTimeImmutable $observedOn, string $source): self
    {
        if (1 !== preg_match('/^(\d+)(?:\.(\d+))?$/D', $rate, $parts)) {
            throw InvalidRate::notADecimal($rate);
        }

        $fraction = rtrim($parts[2] ?? '', '0');
        $digits = ltrim($parts[1].$fraction, '0');

        if (\strlen($digits) > self::MAX_DIGITS || \strlen($fraction) > self::MAX_DIGITS) {
            throw InvalidRate::tooPrecise($rate, self::MAX_DIGITS);
        }

        return self::ofRatio($from, $to, (int) $digits, 10 ** \strlen($fraction), $observedOn, $source);
    }

    /**
     * A rate as the exact ratio `$numerator / $denominator` units of `$to` for one unit of `$from`.
     *
     * @throws InvalidRate when the ratio is not positive, or is not 1 between a currency and itself
     */
    public static function ofRatio(Currency $from, Currency $to, int $numerator, int $denominator, DateTimeImmutable $observedOn, string $source): self
    {
        if ($numerator <= 0 || $denominator <= 0) {
            throw InvalidRate::notPositive();
        }

        $divisor = self::gcd($numerator, $denominator);
        $numerator = intdiv($numerator, $divisor);
        $denominator = intdiv($denominator, $divisor);

        if ($from->equals($to) && $numerator !== $denominator) {
            throw InvalidRate::notIdentity($from);
        }

        return new self($from, $to, $numerator, $denominator, $observedOn, $source);
    }

    /**
     * The same rate read the other way, exact.
     */
    public function inverse(): self
    {
        return new self($this->to, $this->from, $this->denominator, $this->numerator, $this->observedOn, $this->source);
    }

    /**
     * This rate followed by `$next`, which starts where this one ends: CAD → EUR then EUR → USD gives CAD → USD.
     *
     * The chain is as old as its oldest rate, and names both sources when they differ.
     *
     * @throws InvalidRate          when `$next` does not start from this rate's target
     * @throws ConversionOutOfRange when the exact ratio leaves the native integer
     */
    public function then(self $next): self
    {
        if (!$next->from->equals($this->to)) {
            throw InvalidRate::doesNotApply($next->from, $this->to);
        }

        // Reduced crosswise first, so that the products stay as small as the result allows.
        $left = self::gcd($this->numerator, $next->denominator);
        $right = self::gcd($next->numerator, $this->denominator);

        return self::ofRatio(
            $this->from,
            $next->to,
            $this->multiply(intdiv($this->numerator, $left), intdiv($next->numerator, $right)),
            $this->multiply(intdiv($this->denominator, $right), intdiv($next->denominator, $left)),
            min($this->observedOn, $next->observedOn),
            $this->source === $next->source ? $this->source : $this->source.' + '.$next->source,
        );
    }

    /**
     * The amount in the target currency, rounded half away from zero to the precision of that currency.
     *
     * @throws InvalidRate          when the amount is not in the currency the rate starts from
     * @throws ConversionOutOfRange when the exact arithmetic leaves the native integer
     */
    public function convert(Money $amount): Money
    {
        if (!$amount->currency->equals($this->from)) {
            throw InvalidRate::doesNotApply($amount->currency, $this->from);
        }

        $shift = $this->to->fractionDigits() - $this->from->fractionDigits();
        $numerator = $this->multiply($this->multiply($amount->minorUnits, $this->numerator), 10 ** max(0, $shift));
        $denominator = $this->multiply($this->denominator, 10 ** max(0, -$shift));

        return Money::of($this->divideRounded($numerator, $denominator), $this->to);
    }

    /**
     * The rate as a decimal rounded half away from zero to `$fractionDigits` digits: `1.3316`, to show beside a price.
     *
     * @param non-negative-int $fractionDigits
     *
     * @throws ConversionOutOfRange when the scaled ratio leaves the native integer
     */
    public function toDecimal(int $fractionDigits): string
    {
        $scaled = (string) $this->divideRounded($this->multiply($this->numerator, 10 ** $fractionDigits), $this->denominator);

        if (0 === $fractionDigits) {
            return $scaled;
        }

        $scaled = str_pad($scaled, $fractionDigits + 1, '0', \STR_PAD_LEFT);

        return substr($scaled, 0, -$fractionDigits).'.'.substr($scaled, -$fractionDigits);
    }

    private static function gcd(int $first, int $second): int
    {
        while (0 !== $second) {
            [$first, $second] = [$second, $first % $second];
        }

        return $first;
    }

    /**
     * A product that leaves the native integer becomes a float in PHP; a ratio never does.
     */
    private function multiply(int $first, int $second): int
    {
        return $this->inRange($first * $second);
    }

    private function inRange(float|int $product): int
    {
        if (!\is_int($product)) {
            throw ConversionOutOfRange::create();
        }

        return $product;
    }

    /**
     * The quotient rounded half away from zero, for a positive divisor; the remainder is compared with what is left
     * of the divisor rather than doubled, which could leave the native integer.
     */
    private function divideRounded(int $dividend, int $divisor): int
    {
        $quotient = intdiv($dividend, $divisor);
        $remainder = abs($dividend % $divisor);

        if ($remainder >= $divisor - $remainder) {
            $quotient += $dividend <=> 0;
        }

        return $quotient;
    }
}
