<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Phil\CurrencyDisplay\Exception\InvalidRate;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\Money\Currency;
use Phil\Money\Exception\UnknownCurrency;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The daily exchange rates of the Bank of Canada, read from its Valet API: free, without a key, one rate per business
 * day around 16:30 Eastern time, each a number of Canadian dollars for one unit of the currency.
 *
 * One request reads the group `FX_RATES_DAILY` over the ten days before the one asked, enough to reach back over a
 * long weekend and the holidays around it; the latest observation on or before the day is kept. A series of a
 * currency the CLDR data does not know, or without a usable value that day, is left out rather than failing the rest.
 */
final readonly class BankOfCanadaRateSource implements ReferenceRateSource
{
    public const string ENDPOINT = 'https://www.bankofcanada.ca/valet/observations/group/FX_RATES_DAILY/json';

    public const string SOURCE = 'Bank of Canada';

    /** How far back a request reaches for the last business day. */
    private const int DAYS_BACK = 10;

    public function __construct(
        private HttpClientInterface $http,
        private string $endpoint = self::ENDPOINT,
    ) {
    }

    public function quotes(DateTimeImmutable $day): ReferenceQuotes
    {
        $last = $day->format('Y-m-d');

        try {
            $answer = $this->http->request('GET', $this->endpoint, ['query' => [
                'start_date' => $day->modify(\sprintf('-%d days', self::DAYS_BACK))->format('Y-m-d'),
                'end_date' => $last,
            ]])->toArray();
        } catch (ExceptionInterface $exception) {
            throw RateUnavailable::sourceFailed(self::SOURCE, $exception->getMessage(), $exception);
        }

        $latest = null;
        $latestKey = '';

        foreach (\is_array($answer['observations'] ?? null) ? $answer['observations'] : [] as $observation) {
            $observedOn = \is_array($observation) ? Day::read($observation['d'] ?? null) : null;
            $key = $observedOn?->format('Y-m-d') ?? '';

            if ($observedOn instanceof DateTimeImmutable && $key <= $last && $key > $latestKey) {
                $latest = [$observedOn, $observation];
                $latestKey = $key;
            }
        }

        if (null === $latest) {
            throw RateUnavailable::nothingOnOrBefore($day, self::SOURCE);
        }

        return $this->read($latest[1], $latest[0]);
    }

    /**
     * @param array<array-key, mixed> $observation
     */
    private function read(array $observation, DateTimeImmutable $observedOn): ReferenceQuotes
    {
        $canadianDollar = Currency::of('CAD');
        $quotes = [];

        foreach ($observation as $series => $value) {
            if (1 !== preg_match('/^FX([A-Z]{3})CAD$/D', (string) $series, $code) || !\is_array($value) || !\is_string($value['v'] ?? null)) {
                continue;
            }

            try {
                $quotes[] = ExchangeRate::ofDecimal(Currency::of($code[1]), $canadianDollar, $value['v'], $observedOn, self::SOURCE)->inverse();
            } catch (InvalidRate|UnknownCurrency) {
                continue;
            }
        }

        return new ReferenceQuotes($canadianDollar, $observedOn, self::SOURCE, ...$quotes);
    }
}
