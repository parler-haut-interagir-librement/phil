<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Phil\CurrencyDisplay\Exception\InvalidRate;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\Money\Currency;

/**
 * The rates a source publishes for one day, each from its reference currency: the Canadian dollar for the Bank of
 * Canada, the euro for the European Central Bank.
 *
 * Any two quoted currencies, or a quoted one and the reference, give a rate through the reference.
 */
final readonly class ReferenceQuotes
{
    /** @var array<string, ExchangeRate> the rates from the reference, by target code */
    private array $quotes;

    /**
     * @throws InvalidRate when a rate does not start from the reference currency
     */
    public function __construct(
        public Currency $base,
        public DateTimeImmutable $observedOn,
        public string $source,
        ExchangeRate ...$quotes,
    ) {
        $byCode = [];

        foreach ($quotes as $quote) {
            if (!$quote->from->equals($base)) {
                throw InvalidRate::notFrom($base, $quote->from);
            }

            $byCode[$quote->to->code] = $quote;
        }

        $this->quotes = $byCode;
    }

    /**
     * @throws RateUnavailable when either currency is neither the reference nor quoted
     */
    public function rate(Currency $from, Currency $to): ExchangeRate
    {
        return $this->fromBase($from)->inverse()->then($this->fromBase($to));
    }

    /**
     * @return list<Currency> the currencies a rate is known for, the reference first
     */
    public function currencies(): array
    {
        return [$this->base, ...array_map(static fn (ExchangeRate $quote): Currency => $quote->to, array_values($this->quotes))];
    }

    private function fromBase(Currency $currency): ExchangeRate
    {
        if ($currency->equals($this->base)) {
            return ExchangeRate::ofRatio($this->base, $this->base, 1, 1, $this->observedOn, $this->source);
        }

        return $this->quotes[$currency->code] ?? throw RateUnavailable::notQuoted($currency, $this->source);
    }
}
