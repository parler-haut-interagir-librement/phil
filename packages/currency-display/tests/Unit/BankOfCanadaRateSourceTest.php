<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\CurrencyDisplay\BankOfCanadaRateSource;
use Phil\CurrencyDisplay\Day;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(BankOfCanadaRateSource::class)]
#[CoversClass(Day::class)]
#[CoversClass(RateUnavailable::class)]
final class BankOfCanadaRateSourceTest extends TestCase
{
    public function testTheLatestBusinessDayOnOrBeforeTheDayIsRead(): void
    {
        $response = new MockResponse((string) file_get_contents(__DIR__.'/../Fixture/valet-fx-rates-daily.json'));
        $http = new MockHttpClient($response);

        $quotes = new BankOfCanadaRateSource($http)->quotes(new DateTimeImmutable('2026-12-06 18:00', new DateTimeZone('America/Toronto')));

        self::assertSame('GET', $response->getRequestMethod());
        self::assertSame(BankOfCanadaRateSource::ENDPOINT.'?start_date=2026-11-26&end_date=2026-12-06', $response->getRequestUrl());
        self::assertSame(['CAD', '2026-12-04', 'Bank of Canada'], [$quotes->base->code, $quotes->observedOn->format('Y-m-d'), $quotes->source]);
        self::assertSame('UTC', $quotes->observedOn->getTimezone()->getName());
        self::assertSame(['CAD', 'USD', 'EUR', 'JPY'], array_map(static fn (Currency $currency): string => $currency->code, $quotes->currencies()));
        self::assertSame('1.3316', $quotes->rate(Currency::of('USD'), Currency::of('CAD'))->toDecimal(4));
        self::assertSame('0.009123', $quotes->rate(Currency::of('JPY'), Currency::of('CAD'))->toDecimal(6));
        self::assertSame('Bank of Canada', $quotes->rate(Currency::of('USD'), Currency::of('CAD'))->source);
    }

    public function testAnObservationAfterTheDayIsLeftOutWhateverItsPlaceAndTheFirstOfADayKept(): void
    {
        $http = new MockHttpClient(new JsonMockResponse(['observations' => [
            ['d' => '2026-12-05', 'FXUSDCAD' => ['v' => '1.40']],
            ['d' => '2026-12-03', 'FXUSDCAD' => ['v' => '1.20']],
            ['d' => '2026-12-04', 'FXUSDCAD' => ['v' => '1.30']],
            ['d' => '2026-12-02', 'FXUSDCAD' => ['v' => '1.10']],
            ['d' => '2026-12-04', 'FXUSDCAD' => ['v' => '1.35']],
        ]]));

        $quotes = new BankOfCanadaRateSource($http, 'https://valet.test/fx')->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame(['2026-12-04', '1.30'], [$quotes->observedOn->format('Y-m-d'), $quotes->rate(Currency::of('USD'), Currency::of('CAD'))->toDecimal(2)]);
    }

    public function testASeriesThatCannotBeReadIsLeftOut(): void
    {
        $http = new MockHttpClient(new JsonMockResponse(['observations' => [[
            'd' => '2026-12-04',
            'FXUSDCAD' => ['v' => '1.3316'],
            'FXXYZCAD' => ['v' => '2.0'],
            'FXEURCAD' => ['v' => ''],
            'FXGBPCAD' => ['v' => 1.7],
            'FXAUDCAD' => '0.9',
            'FXCHFCAD' => ['x' => '1.5'],
            'FXCADCAD' => ['v' => '2'],
            'AVG.INTWO' => ['v' => '1.1'],
            'fxjpycad' => ['v' => '0.009'],
            'FXJPYCADX' => ['v' => '0.009'],
            'XFXNOKCAD' => ['v' => '0.12'],
            "FXNOKCAD\n" => ['v' => '0.12'],
            'FXMXNCAD' => ['v' => '0.07'],
        ]]]));

        $quotes = new BankOfCanadaRateSource($http)->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame(['CAD', 'USD', 'MXN'], array_map(static fn (Currency $currency): string => $currency->code, $quotes->currencies()));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function answersWithoutADay(): iterable
    {
        yield 'no observations' => [['terms' => []]];
        yield 'observations not a list' => [['observations' => 'none']];
        yield 'empty' => [['observations' => []]];
        yield 'only later days' => [['observations' => [['d' => '2026-12-05', 'FXUSDCAD' => ['v' => '1.3']]]]];
        yield 'an observation not an object' => [['observations' => ['2026-12-04']]];
        yield 'no date' => [['observations' => [['FXUSDCAD' => ['v' => '1.3']]]]];
        yield 'a date not a string' => [['observations' => [['d' => 20261204]]]];
        yield 'a date that does not exist' => [['observations' => [['d' => '2026-02-30']]]];
        yield 'a date with a time' => [['observations' => [['d' => '2026-12-04T10:00']]]];
    }

    /**
     * @param array<array-key, mixed> $answer
     */
    #[DataProvider('answersWithoutADay')]
    public function testAnAnswerWithoutADayOnOrBeforeIsUnavailable(array $answer): void
    {
        $source = new BankOfCanadaRateSource(new MockHttpClient(new JsonMockResponse($answer)));

        $this->expectException(RateUnavailable::class);
        $this->expectExceptionMessageIs('Bank of Canada has no rate on or before 2026-12-04.');

        $source->quotes(new DateTimeImmutable('2026-12-04'));
    }

    /**
     * @return iterable<string, array{MockResponse}>
     */
    public static function failures(): iterable
    {
        yield 'a server error' => [new MockResponse('{}', ['http_code' => 503])];
        yield 'not JSON' => [new MockResponse('<html>')];
        yield 'a cut connection' => [new MockResponse([new RuntimeException('cut')])];
    }

    #[DataProvider('failures')]
    public function testASourceThatFailsIsUnavailable(MockResponse $response): void
    {
        $source = new BankOfCanadaRateSource(new MockHttpClient($response));

        try {
            $source->quotes(new DateTimeImmutable('2026-12-04'));
            self::fail('The failure was not reported.');
        } catch (RateUnavailable $rateUnavailable) {
            self::assertNotNull($rateUnavailable->getPrevious());
            self::assertSame('Bank of Canada gave no usable rates: '.$rateUnavailable->getPrevious()->getMessage(), $rateUnavailable->getMessage());
        }
    }
}
