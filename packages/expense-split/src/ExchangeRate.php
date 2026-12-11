<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Internal\Rules;
use Phil\Money\Currency;
use Phil\Money\Money;

/**
 * The rate an expense paid in another currency was converted at, fixed on the day it was paid: a later rate never
 * changes what the group owes. The library holds no rates; the application gives the one it trusts, such as the Bank
 * of Canada's, or the one on the card statement.
 */
final readonly class ExchangeRate
{
    /**
     * Six digits before the point and eight after: with the four decimals a currency has at most, the rate as an
     * integer of the target's unit holds in 18 digits, below the native limit.
     */
    private const string RATE = '/^(?!0+(?:\.0+)?$)(0|[1-9]\d{0,5})(?:\.(\d{1,8}))?$/D';

    private function __construct(
        public Currency $from,
        public Currency $to,
        public string $rate,
    ) {
    }

    /**
     * @param string $rate how many units of `$to` one unit of `$from` is worth, such as "1.3725": above zero, six
     *                     digits before the point and eight after at most
     *
     * @throws InvalidGroup when the rate is not such a number, or both currencies are the same
     */
    public static function of(Currency $from, Currency $to, string $rate): self
    {
        if ($from->equals($to)) {
            throw InvalidGroup::because(\sprintf('a rate converts between two currencies, not from %s to itself', $from->code));
        }

        if (1 !== preg_match(self::RATE, $rate)) {
            throw InvalidGroup::because(\sprintf('the rate "%s" is not a number above zero, with six digits before the point and eight after at most', $rate));
        }

        return new self($from, $to, $rate);
    }

    /**
     * The amount in the other currency, rounded to its unit half away from zero, as a bank rounds a conversion.
     *
     * @throws InvalidGroup when the amount is not in `$from`, or converts to nothing or to more than the library holds
     */
    public function convert(Money $amount): Money
    {
        if (!$amount->currency->equals($this->from)) {
            throw InvalidGroup::because(\sprintf('the rate converts from %s, not from %s', $this->from->code, $amount->currency->code));
        }

        [$whole, $fraction] = explode('.', $this->rate.'.');
        $rateUnits = (int) ($whole.$fraction.str_repeat('0', $this->to->fractionDigits()));
        $denominator = (int) ('1'.str_repeat('0', \strlen($fraction) + $this->from->fractionDigits()));

        if ($amount->minorUnits > intdiv(\PHP_INT_MAX, $rateUnits)) {
            throw InvalidGroup::because(\sprintf('%s %s is too large to convert', $amount->toDecimal(), $amount->currency->code));
        }

        $numerator = $rateUnits * $amount->minorUnits;
        $converted = intdiv($numerator, $denominator);

        if (2 * ($numerator % $denominator) >= $denominator) {
            ++$converted;
        }

        return Rules::amount(Money::of($converted, $this->to), \sprintf('%s %s converted', $amount->toDecimal(), $amount->currency->code));
    }
}
