<?php

declare(strict_types=1);

namespace Phil\CommercePaypalBundle\Infrastructure\PayPal;

use InvalidArgumentException;
use Phil\Money\Currency;
use Phil\Money\Exception\MoneyException;
use Phil\Money\Money;

/**
 * Amounts as PayPal writes them: a `currency_code` and a decimal `value`, such as `12.34`, or `1200` for the yen.
 *
 * Only the currencies PayPal's REST API takes are written, and of those only the ones PayPal counts as ISO 4217 does,
 * which is how phil/money counts them. The Hungarian forint and the New Taiwan dollar are the exceptions — PayPal
 * takes them without decimals, ISO 4217 with two —, so they are refused rather than rounded.
 */
final readonly class PayPalAmount
{
    /** @see https://developer.paypal.com/reference/currency-codes/ */
    public const array CURRENCIES = ['AUD', 'BRL', 'CAD', 'CHF', 'CNY', 'CZK', 'DKK', 'EUR', 'GBP', 'HKD', 'ILS', 'JPY', 'MXN', 'MYR', 'NOK', 'NZD', 'PHP', 'PLN', 'SEK', 'SGD', 'THB', 'USD'];

    private function __construct()
    {
    }

    /**
     * The `amount` object of a request, for a positive amount.
     *
     * @return array{currency_code: string, value: string}
     *
     * @throws InvalidArgumentException when the amount is not positive, or its currency is not one PayPal is asked for
     */
    public static function fields(Money $money): array
    {
        if (!\in_array($money->currency->code, self::CURRENCIES, true)) {
            throw new InvalidArgumentException(\sprintf('PayPal is not asked for %s: this adapter takes %s.', $money->currency->code, implode(', ', self::CURRENCIES)));
        }

        if (!$money->isPositive()) {
            throw new InvalidArgumentException('PayPal is asked for positive amounts only.');
        }

        return ['currency_code' => $money->currency->code, 'value' => $money->toDecimal()];
    }

    /**
     * The amount of an `amount` object PayPal wrote, when it is positive and in a currency of this adapter.
     */
    public static function read(PayPalObject $amount): ?Money
    {
        $currency = $amount->string('currency_code');
        $value = $amount->string('value');

        if (null === $currency || null === $value || !\in_array($currency, self::CURRENCIES, true) || 1 !== preg_match('/^\d{1,15}(?:\.\d{1,2})?$/D', $value)) {
            return null;
        }

        try {
            $money = Money::ofDecimal($value, Currency::of($currency));
        } catch (MoneyException) {
            return null;
        }

        return $money->isPositive() ? $money : null;
    }
}
