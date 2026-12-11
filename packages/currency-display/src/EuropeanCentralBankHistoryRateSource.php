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
use ZipArchive;

/**
 * Every euro foreign exchange reference rate of the European Central Bank since 4 January 1999, from the ZIP archive
 * of its CSV file: the source of a day older than the 90 days of {@see EuropeanCentralBankRateSource}.
 *
 * The CSV file has a `Date` column then a column per currency, a row per TARGET business day and `N/A` where a
 * currency was not quoted that day. The latest row on or before the day asked is kept.
 *
 * The archive is refused when it is larger than 8 MiB, holds anything but a single entry, or declares its entry
 * larger than 32 MiB once inflated; no more than that is ever inflated, whatever the entry declares.
 */
final readonly class EuropeanCentralBankHistoryRateSource implements ReferenceRateSource
{
    public const string ENDPOINT = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.zip';

    private const int MAX_ARCHIVE_BYTES = 8_388_608;

    private const int MAX_CSV_BYTES = 33_554_432;

    public function __construct(
        private HttpClientInterface $http,
        private string $endpoint = self::ENDPOINT,
    ) {
    }

    public function quotes(DateTimeImmutable $day): ReferenceQuotes
    {
        try {
            $archive = $this->http->request('GET', $this->endpoint)->getContent();
        } catch (ExceptionInterface $exception) {
            throw RateUnavailable::sourceFailed(EuropeanCentralBankRateSource::SOURCE, $exception->getMessage(), $exception);
        }

        $rows = $this->rows($this->csv($archive));
        $header = array_shift($rows) ?? [];

        if ('date' !== strtolower($header[0] ?? '')) {
            throw RateUnavailable::sourceFailed(EuropeanCentralBankRateSource::SOURCE, 'the CSV file does not start with a "Date" column.');
        }

        $last = $day->format('Y-m-d');
        $latest = null;
        $latestKey = '';

        foreach ($rows as $row) {
            $observedOn = Day::read($row[0]);
            $key = $observedOn?->format('Y-m-d') ?? '';

            if ($observedOn instanceof DateTimeImmutable && $key <= $last && $key > $latestKey) {
                $latest = [$observedOn, $row];
                $latestKey = $key;
            }
        }

        if (null === $latest) {
            throw RateUnavailable::nothingOnOrBefore($day, EuropeanCentralBankRateSource::SOURCE);
        }

        return $this->read($header, $latest[1], $latest[0]);
    }

    private function csv(string $archive): string
    {
        if (\strlen($archive) > self::MAX_ARCHIVE_BYTES) {
            throw RateUnavailable::sourceFailed(EuropeanCentralBankRateSource::SOURCE, 'the archive is larger than 8 MiB.');
        }

        // ZipArchive opens a file only: the archive goes through a temporary one, removed whatever happens.
        $path = tempnam(sys_get_temp_dir(), 'phil-ecb-');

        if (false === $path) {
            throw RateUnavailable::sourceFailed(EuropeanCentralBankRateSource::SOURCE, 'no temporary file could be created.');
        }

        try {
            file_put_contents($path, $archive);
            $zip = new ZipArchive();

            if (true !== $zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS)) {
                throw RateUnavailable::sourceFailed(EuropeanCentralBankRateSource::SOURCE, 'the answer is not a ZIP archive.');
            }

            return $this->entry($zip);
        } finally {
            unlink($path);
        }
    }

    private function entry(ZipArchive $zip): string
    {
        $size = $zip->statIndex(0)['size'] ?? null;

        if (1 !== $zip->numFiles || !\is_int($size)) {
            throw RateUnavailable::sourceFailed(EuropeanCentralBankRateSource::SOURCE, 'the archive does not hold a single file.');
        }

        if ($size > self::MAX_CSV_BYTES) {
            throw RateUnavailable::sourceFailed(EuropeanCentralBankRateSource::SOURCE, 'the CSV file is larger than 32 MiB.');
        }

        // The declared size is the archive's word only: a forged one cannot make more than the limit inflate.
        // A corrupt entry raises a warning before the `false` that already says so.
        set_error_handler(static fn (): bool => true, \E_WARNING);
        $csv = $zip->getFromIndex(0, self::MAX_CSV_BYTES + 1);
        restore_error_handler();

        if (!\is_string($csv) || \strlen($csv) > self::MAX_CSV_BYTES) {
            throw RateUnavailable::sourceFailed(EuropeanCentralBankRateSource::SOURCE, 'the CSV file cannot be read.');
        }

        return $csv;
    }

    /**
     * @return list<list<string>> the cells of each line that has any, trimmed
     */
    private function rows(string $csv): array
    {
        $rows = [];

        foreach (explode("\n", str_replace("\r", "\n", $csv)) as $line) {
            if ('' !== trim($line)) {
                $rows[] = array_map(trim(...), explode(',', $line));
            }
        }

        return $rows;
    }

    /**
     * @param list<string> $header
     * @param list<string> $row
     */
    private function read(array $header, array $row, DateTimeImmutable $observedOn): ReferenceQuotes
    {
        $euro = Currency::of('EUR');
        $quotes = [];

        // The `Date` column names no currency, and is left out with the codes the CLDR data does not know.
        foreach ($header as $column => $code) {
            try {
                $quotes[] = ExchangeRate::ofDecimal($euro, Currency::of($code), $row[$column] ?? '', $observedOn, EuropeanCentralBankRateSource::SOURCE);
            } catch (InvalidRate|UnknownCurrency) {
                continue;
            }
        }

        return new ReferenceQuotes($euro, $observedOn, EuropeanCentralBankRateSource::SOURCE, ...$quotes);
    }
}
