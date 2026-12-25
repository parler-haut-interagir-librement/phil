<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

use DateTimeImmutable;
use Dom\DocumentType;
use Dom\Element;
use Dom\XMLDocument;
use DOMException;
use Phil\CurrencyDisplay\Exception\InvalidRate;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\Money\Currency;
use Phil\Money\Exception\UnknownCurrency;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use ValueError;

/**
 * The euro foreign exchange reference rates of the European Central Bank: free, without a key, one rate per TARGET
 * business day around 16:00 Central European time, each a number of units of the currency for one euro.
 *
 * The file of the last 90 days is read, and the latest day on or before the one asked is kept: an older day is
 * unavailable. The document is refused before it is parsed when it is larger than 2 MiB or declares a DTD, so that no
 * entity is ever expanded or fetched, and it is parsed without network access. A currency the CLDR data does not
 * know, or a rate that is not one, is left out rather than failing the rest.
 */
final readonly class EuropeanCentralBankRateSource implements ReferenceRateSource
{
    public const string ENDPOINT = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';

    public const string SOURCE = 'European Central Bank';

    private const string XML_NAMESPACE = 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref';

    private const int MAX_BYTES = 2_097_152;

    public function __construct(
        private HttpClientInterface $http,
        private string $endpoint = self::ENDPOINT,
    ) {
    }

    public function quotes(DateTimeImmutable $day): ReferenceQuotes
    {
        try {
            $xml = $this->http->request('GET', $this->endpoint)->getContent();
        } catch (ExceptionInterface $exception) {
            throw RateUnavailable::sourceFailed(self::SOURCE, $exception->getMessage(), $exception);
        }

        $last = $day->format('Y-m-d');
        $latest = null;
        $latestKey = '';

        foreach ($this->document($xml)->getElementsByTagNameNS(self::XML_NAMESPACE, 'Cube') as $cube) {
            $observedOn = Day::read($cube->getAttribute('time'));
            $key = $observedOn?->format('Y-m-d') ?? '';

            if ($observedOn instanceof DateTimeImmutable && $key <= $last && $key > $latestKey) {
                $latest = [$observedOn, $cube];
                $latestKey = $key;
            }
        }

        if (null === $latest) {
            throw RateUnavailable::nothingOnOrBefore($day, self::SOURCE);
        }

        return $this->read($latest[1], $latest[0]);
    }

    private function document(string $xml): XMLDocument
    {
        if (\strlen($xml) > self::MAX_BYTES) {
            throw RateUnavailable::sourceFailed(self::SOURCE, 'the answer is larger than 2 MiB.');
        }

        if (1 === preg_match('/<!DOCTYPE|<!ENTITY/i', $xml)) {
            throw RateUnavailable::sourceFailed(self::SOURCE, 'the answer declares a DTD.');
        }

        $errors = libxml_use_internal_errors(true);

        try {
            $document = XMLDocument::createFromString($xml, \LIBXML_NONET);
        } catch (DOMException|ValueError $exception) {
            throw RateUnavailable::sourceFailed(self::SOURCE, 'the answer is not well-formed XML.', $exception);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($errors);
        }

        // Checked again on the tree: a document in UTF-16 or UTF-32 hides its declaration from the search above.
        if ($document->doctype instanceof DocumentType) {
            throw RateUnavailable::sourceFailed(self::SOURCE, 'the answer declares a DTD.');
        }

        return $document;
    }

    private function read(Element $day, DateTimeImmutable $observedOn): ReferenceQuotes
    {
        $euro = Currency::of('EUR');
        $quotes = [];

        foreach ($day->getElementsByTagNameNS(self::XML_NAMESPACE, 'Cube') as $cube) {
            try {
                $quotes[] = ExchangeRate::ofDecimal($euro, Currency::of($cube->getAttribute('currency') ?? ''), $cube->getAttribute('rate') ?? '', $observedOn, self::SOURCE);
            } catch (InvalidRate|UnknownCurrency) {
                continue;
            }
        }

        return new ReferenceQuotes($euro, $observedOn, self::SOURCE, ...$quotes);
    }
}
