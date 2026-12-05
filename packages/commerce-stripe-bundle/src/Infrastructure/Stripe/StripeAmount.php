<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Infrastructure\Stripe;

use InvalidArgumentException;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * Amounts as Stripe writes them: an integer of the currency's smallest unit and a currency code in lowercase.
 *
 * Stripe counts most currencies as ISO 4217 does, which is how phil/money counts their minor units. The Icelandic
 * króna and the Ugandan shilling are the exceptions — Stripe writes them with two decimals that must be zero —, so
 * they are refused rather than charged a hundred times too little or too much.
 */
final readonly class StripeAmount
{
    /** The currencies Stripe does not count in their ISO 4217 minor units. */
    public const array REFUSED = ['ISK', 'UGX'];

    private function __construct()
    {
    }

    /**
     * The fields `amount` and `currency` of a request, for a positive amount.
     *
     * @return array{amount: int, currency: string}
     *
     * @throws InvalidArgumentException when the amount is not positive, or its currency is one Stripe counts otherwise
     */
    public static function fields(Money $money): array
    {
        self::checkCurrency($money->currency->code);

        if (!$money->isPositive()) {
            throw new InvalidArgumentException('Stripe is asked for positive amounts only.');
        }

        return ['amount' => $money->minorUnits, 'currency' => strtolower($money->currency->code)];
    }

    /**
     * The amount of Stripe's fields `amount` and `currency`, when both are there and the amount is positive.
     */
    public static function read(?int $amount, ?string $currency): ?Money
    {
        if (null === $amount || $amount < 1 || null === $currency || 1 !== preg_match('/^[a-z]{3}$/D', $currency)) {
            return null;
        }

        $code = strtoupper($currency);

        if (\in_array($code, self::REFUSED, true)) {
            return null;
        }

        try {
            return Money::of($amount, Currency::of($code));
        } catch (MoneyException) {
            return null;
        }
    }

    private static function checkCurrency(string $code): void
    {
        if (\in_array($code, self::REFUSED, true)) {
            throw new InvalidArgumentException(\sprintf('Stripe counts %s otherwise than in its minor units: this adapter does not charge it.', $code));
        }
    }
}
