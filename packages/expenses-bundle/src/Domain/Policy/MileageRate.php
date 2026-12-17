<?php

declare(strict_types=1);

namespace Phil\ExpensesBundle\Domain\Policy;

use Phil\ExpensesBundle\Domain\Exception\ExpenseRefused;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The rate the organization publishes for each unit of distance driven, such as 0.705 $ a kilometre: kept in
 * hundredths of the currency's minor unit, since published rates go a decimal or two finer than the cent.
 */
final readonly class MileageRate
{
    /** A hundred units of the currency per unit of distance: above, the rate is a typing error. */
    private const int MAXIMUM = 1_000_000;

    private function __construct(
        public int $hundredthsOfMinor,
        public Currency $currency,
        public string $unit,
    ) {
    }

    public static function of(int $hundredthsOfMinor, Currency $currency, string $unit): self
    {
        if ($hundredthsOfMinor < 1 || $hundredthsOfMinor > self::MAXIMUM) {
            throw ExpenseRefused::invalidPolicy('the mileage rate is above zero and at most 100 units of the currency');
        }

        if (!\in_array($unit, ['km', 'mi'], true)) {
            throw ExpenseRefused::invalidPolicy('the mileage unit is "km" or "mi"');
        }

        return new self($hundredthsOfMinor, $currency, $unit);
    }

    /**
     * Reads a published rate such as `0.705`: two decimals finer than the currency at most.
     */
    public static function ofDecimal(string $rate, Currency $currency, string $unit): self
    {
        $decimals = $currency->fractionDigits() + 2;

        if (1 !== preg_match('/\A(\d{1,3})(?:\.(\d+))?\z/', $rate, $parts) || \strlen($parts[2] ?? '') > $decimals) {
            throw ExpenseRefused::invalidPolicy(\sprintf('the mileage rate is a decimal of at most %d places', $decimals));
        }

        return self::of((int) ($parts[1].str_pad($parts[2] ?? '', $decimals, '0')), $currency, $unit);
    }

    /**
     * The amount of a distance, rounded half up to the minor unit.
     */
    public function amountFor(Distance $distance): Money
    {
        return Money::of(intdiv($distance->tenths * $this->hundredthsOfMinor + 500, 1000), $this->currency);
    }
}
