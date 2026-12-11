<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use DateTimeImmutable;
use Phil\CurrencyDisplay\Day;
use Phil\CurrencyDisplay\EuropeanCentralBankHistoryRateSource;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use ZipArchive;

#[CoversClass(EuropeanCentralBankHistoryRateSource::class)]
#[CoversClass(Day::class)]
#[CoversClass(RateUnavailable::class)]
final class EuropeanCentralBankHistoryRateSourceTest extends TestCase
{
    // The CSV file the bank zips, cut to two days of December 2026 and the first two of the euro.
    private const string FIXTURE = __DIR__.'/../Fixture/eurofxref-hist.csv';

    public function testTheLatestBusinessDayOnOrBeforeTheDayIsRead(): void
    {
        $response = new MockResponse($this->fixture());

        $quotes = new EuropeanCentralBankHistoryRateSource(new MockHttpClient($response))->quotes(new DateTimeImmutable('2026-12-06'));

        self::assertSame(['GET', EuropeanCentralBankHistoryRateSource::ENDPOINT], [$response->getRequestMethod(), $response->getRequestUrl()]);
        self::assertSame(['EUR', '2026-12-04', 'European Central Bank'], [$quotes->base->code, $quotes->observedOn->format('Y-m-d'), $quotes->source]);
        self::assertSame(['EUR', 'USD', 'JPY', 'CAD'], $this->codes($quotes->currencies()));
        self::assertSame('1.0973', $quotes->rate(Currency::of('EUR'), Currency::of('USD'))->toDecimal(4));
        self::assertSame('1.3316', $quotes->rate(Currency::of('USD'), Currency::of('CAD'))->toDecimal(4));
    }

    public function testADayOfTheFirstWeekOfTheEuroIsRead(): void
    {
        $http = new MockHttpClient(new MockResponse($this->fixture()));

        $quotes = new EuropeanCentralBankHistoryRateSource($http, 'https://ecb.test/hist.zip')->quotes(new DateTimeImmutable('1999-01-04 23:00'));

        self::assertSame('1999-01-04', $quotes->observedOn->format('Y-m-d'));
        self::assertSame(['EUR', 'USD', 'JPY', 'CYP', 'CAD'], $this->codes($quotes->currencies()));
        self::assertSame('0.58231', $quotes->rate(Currency::of('EUR'), Currency::of('CYP'))->toDecimal(5));
    }

    public function testADayBeforeTheEuroIsUnavailable(): void
    {
        $http = new MockHttpClient(new MockResponse($this->fixture()));

        $this->expectExceptionObject(new RateUnavailable('European Central Bank has no rate on or before 1998-12-31.'));

        new EuropeanCentralBankHistoryRateSource($http)->quotes(new DateTimeImmutable('1998-12-31'));
    }

    public function testRowsAreReadWhateverTheirOrderAndTheFirstOfADayIsKept(): void
    {
        $csv = "Date,USD\r\n\r\n2026-12-03,1.0970\r\n2026-12-04,1.0973\r\nnot a day,9\r\n2026-12-04,1.5\r\n2026-12-05,1.2\r\n";

        $quotes = $this->source($this->zip(['eurofxref-hist.csv' => $csv]))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame(['2026-12-04', '1.0973'], [$quotes->observedOn->format('Y-m-d'), $quotes->rate(Currency::of('EUR'), Currency::of('USD'))->toDecimal(4)]);
    }

    public function testACellThatCannotBeReadIsLeftOut(): void
    {
        $csv = "Date, USD ,XYZ,JPY,CHF,EUR,GBP,,\n2026-12-04, 1.0973 ,2,-160,N/A,2,,0.86,\n";

        $quotes = $this->source($this->zip(['eurofxref-hist.csv' => $csv]))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame(['EUR', 'USD'], $this->codes($quotes->currencies()));
    }

    public function testAShortRowLeavesOutTheCurrenciesItLacks(): void
    {
        $quotes = $this->source($this->zip(['eurofxref-hist.csv' => "Date,USD,JPY\n2026-12-04,1.0973\n"]))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame(['EUR', 'USD'], $this->codes($quotes->currencies()));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'not a ZIP archive' => ['Date,USD', 'the answer is not a ZIP archive.'];
        yield 'an empty answer' => ['', 'the answer is not a ZIP archive.'];
        yield 'an archive larger than 8 MiB' => [str_repeat('x', 8_388_609), 'the archive is larger than 8 MiB.'];
        yield 'an answer of 8 MiB, opened' => [str_repeat('x', 8_388_608), 'the answer is not a ZIP archive.'];
    }

    #[DataProvider('unreadable')]
    public function testAnAnswerThatIsNoArchiveIsUnavailable(string $answer, string $reason): void
    {
        $this->expectExceptionObject(new RateUnavailable('European Central Bank gave no usable rates: '.$reason));

        $this->source($answer)->quotes(new DateTimeImmutable('2026-12-04'));
    }

    public function testAnArchiveOfTwoFilesIsUnavailable(): void
    {
        $this->expectExceptionObject(new RateUnavailable('European Central Bank gave no usable rates: the archive does not hold a single file.'));

        $this->source($this->zip(['a.csv' => "Date,USD\n2026-12-04,1\n", 'b.csv' => '']))->quotes(new DateTimeImmutable('2026-12-04'));
    }

    public function testACsvFileOfThirtyTwoMebibytesIsReadToItsLastByte(): void
    {
        $csv = "Date,USD\n".str_repeat(' ', 33_554_432 - 27)."\n2026-12-04,1.0973";
        self::assertSame(33_554_432, \strlen($csv));

        $quotes = $this->source($this->zip(['eurofxref-hist.csv' => $csv]))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame('1.0973', $quotes->rate(Currency::of('EUR'), Currency::of('USD'))->toDecimal(4));
    }

    public function testACsvFileLargerThanThirtyTwoMebibytesIsRefusedBeforeItIsInflated(): void
    {
        $this->expectExceptionObject(new RateUnavailable('European Central Bank gave no usable rates: the CSV file is larger than 32 MiB.'));

        $this->source($this->zip(['eurofxref-hist.csv' => str_repeat(' ', 33_554_433)]))->quotes(new DateTimeImmutable('2026-12-04'));
    }

    public function testAnEntryLargerThanItsDeclaredSizeIsRefusedOnceTheLimitIsPassed(): void
    {
        $csv = "Date,USD\n2026-12-04,1.0973\n";
        $archive = $this->zip(['eurofxref-hist.csv' => $csv.str_repeat(' ', 33_554_433 - \strlen($csv))]);
        // The uncompressed size, in the local header and in the central directory, forged to 32 MiB.
        $archive = substr_replace($archive, pack('V', 33_554_432), 22, 4);
        $archive = substr_replace($archive, pack('V', 33_554_432), (int) strpos($archive, "PK\x01\x02") + 24, 4);

        $this->expectExceptionObject(new RateUnavailable('European Central Bank gave no usable rates: the CSV file cannot be read.'));

        $this->source($archive)->quotes(new DateTimeImmutable('2026-12-04'));
    }

    public function testAnEntryThatCannotBeInflatedIsUnavailable(): void
    {
        $archive = $this->zip(['eurofxref-hist.csv' => str_repeat("Date,USD\n2026-12-04,1.0973\n", 200)]);
        // The deflated data of the entry starts after its 30-byte local header and its 18-byte name.
        $archive[60] = \chr(\ord($archive[60]) ^ 0xFF);

        error_clear_last();

        try {
            $this->source($archive)->quotes(new DateTimeImmutable('2026-12-04'));
            self::fail('A corrupt entry was read.');
        } catch (RateUnavailable $rateUnavailable) {
            self::assertSame('European Central Bank gave no usable rates: the CSV file cannot be read.', $rateUnavailable->getMessage());
        }

        self::assertNull(error_get_last(), 'The warning of the corrupt entry escaped.');
    }

    public function testLinesEndedByACarriageReturnAloneAreRead(): void
    {
        $quotes = $this->source($this->zip(['eurofxref-hist.csv' => "Date,USD\r2026-12-04,1.0973\r"]))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame('1.0973', $quotes->rate(Currency::of('EUR'), Currency::of('USD'))->toDecimal(4));
    }

    public function testBlankLinesBeforeTheHeaderAreSkipped(): void
    {
        $quotes = $this->source($this->zip(['eurofxref-hist.csv' => "  \t\nDate,USD\n2026-12-04,1.0973\n"]))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame('1.0973', $quotes->rate(Currency::of('EUR'), Currency::of('USD'))->toDecimal(4));
    }

    public function testAFileWithoutADateColumnIsUnavailable(): void
    {
        $this->expectExceptionObject(new RateUnavailable('European Central Bank gave no usable rates: the CSV file does not start with a "Date" column.'));

        $this->source($this->zip(['eurofxref-hist.csv' => "Day,USD\n2026-12-04,1.0973\n"]))->quotes(new DateTimeImmutable('2026-12-04'));
    }

    public function testAnEmptyFileIsUnavailable(): void
    {
        $this->expectExceptionObject(new RateUnavailable('European Central Bank gave no usable rates: the CSV file does not start with a "Date" column.'));

        $this->source($this->zip(['eurofxref-hist.csv' => "\n\n"]))->quotes(new DateTimeImmutable('2026-12-04'));
    }

    public function testAHeaderInCapitalsIsRead(): void
    {
        $quotes = $this->source($this->zip(['eurofxref-hist.csv' => "DATE,USD\n2026-12-04,1.0973\n"]))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame(['EUR', 'USD'], $this->codes($quotes->currencies()));
    }

    public function testAServerErrorIsUnavailable(): void
    {
        $this->expectException(RateUnavailable::class);
        $this->expectExceptionMessageMatches('/^European Central Bank gave no usable rates: HTTP 503/');

        $this->source(new MockResponse('', ['http_code' => 503]))->quotes(new DateTimeImmutable('2026-12-04'));
    }

    public function testNoTemporaryFileIsLeftBehind(): void
    {
        $before = glob(sys_get_temp_dir().'/phil-ecb-*');

        $this->source($this->fixture())->quotes(new DateTimeImmutable('2026-12-04'));

        try {
            $this->source('not an archive')->quotes(new DateTimeImmutable('2026-12-04'));
        } catch (RateUnavailable) {
        }

        self::assertSame($before, glob(sys_get_temp_dir().'/phil-ecb-*'));
    }

    private function fixture(): string
    {
        return $this->zip(['eurofxref-hist.csv' => (string) file_get_contents(self::FIXTURE)]);
    }

    private function source(string|MockResponse $answer): EuropeanCentralBankHistoryRateSource
    {
        return new EuropeanCentralBankHistoryRateSource(new MockHttpClient($answer instanceof MockResponse ? $answer : new MockResponse($answer)));
    }

    /**
     * @param array<string, string> $files
     */
    private function zip(array $files): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test-zip-');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $archive = (string) file_get_contents($path);
        unlink($path);

        return $archive;
    }

    /**
     * @param list<Currency> $currencies
     *
     * @return list<string>
     */
    private function codes(array $currencies): array
    {
        return array_map(static fn (Currency $currency): string => $currency->code, $currencies);
    }
}
