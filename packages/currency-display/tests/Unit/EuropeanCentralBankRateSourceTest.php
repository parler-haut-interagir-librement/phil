<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use DateTimeImmutable;
use DOMException;
use Phil\CurrencyDisplay\Day;
use Phil\CurrencyDisplay\EuropeanCentralBankRateSource;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(EuropeanCentralBankRateSource::class)]
#[CoversClass(Day::class)]
#[CoversClass(RateUnavailable::class)]
final class EuropeanCentralBankRateSourceTest extends TestCase
{
    private const string HEAD = '<?xml version="1.0" encoding="UTF-8"?><gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01" xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube>';

    private const string TAIL = '</Cube></gesmes:Envelope>';

    public function testTheLatestBusinessDayOnOrBeforeTheDayIsRead(): void
    {
        $response = new MockResponse((string) file_get_contents(__DIR__.'/../Fixture/ecb-hist-90d.xml'));

        $quotes = new EuropeanCentralBankRateSource(new MockHttpClient($response))->quotes(new DateTimeImmutable('2026-12-06'));

        self::assertSame(['GET', EuropeanCentralBankRateSource::ENDPOINT], [$response->getRequestMethod(), $response->getRequestUrl()]);
        self::assertSame(['EUR', '2026-12-04', 'European Central Bank'], [$quotes->base->code, $quotes->observedOn->format('Y-m-d'), $quotes->source]);
        self::assertSame(['EUR', 'USD', 'JPY', 'CAD'], array_map(static fn (Currency $currency): string => $currency->code, $quotes->currencies()));
        self::assertSame('1.0973', $quotes->rate(Currency::of('EUR'), Currency::of('USD'))->toDecimal(4));
        self::assertSame('1.3316', $quotes->rate(Currency::of('USD'), Currency::of('CAD'))->toDecimal(4));
    }

    public function testAnEarlierDayIsReadWhenAsked(): void
    {
        $http = new MockHttpClient(new MockResponse((string) file_get_contents(__DIR__.'/../Fixture/ecb-hist-90d.xml')));

        $quotes = new EuropeanCentralBankRateSource($http, 'https://ecb.test/90d.xml')->quotes(new DateTimeImmutable('2026-12-03 23:00'));

        self::assertSame(['2026-12-03', '1.0970'], [$quotes->observedOn->format('Y-m-d'), $quotes->rate(Currency::of('EUR'), Currency::of('USD'))->toDecimal(4)]);
    }

    public function testTheFirstCubeOfADayIsKept(): void
    {
        $xml = self::HEAD
            .'<Cube time="2026-12-04"><Cube currency="USD" rate="1.0973"/></Cube>'
            .'<Cube time="2026-12-04"><Cube currency="USD" rate="1.2"/></Cube>'
            .self::TAIL;

        $quotes = new EuropeanCentralBankRateSource(new MockHttpClient(new MockResponse($xml)))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame('1.0973', $quotes->rate(Currency::of('EUR'), Currency::of('USD'))->toDecimal(4));
    }

    public function testARateThatCannotBeReadIsLeftOut(): void
    {
        $xml = self::HEAD.'<Cube time="2026-12-04">'
            .'<Cube currency="USD" rate="1.0973"/>'
            .'<Cube currency="XYZ" rate="2"/>'
            .'<Cube currency="JPY" rate="-160"/>'
            .'<Cube rate="1.5"/>'
            .'<Cube currency="CHF"/>'
            .'<Cube currency="EUR" rate="2"/>'
            .'<Cube currency="GBP" rate="0.86"/>'
            .'</Cube>'.self::TAIL;

        $quotes = new EuropeanCentralBankRateSource(new MockHttpClient(new MockResponse($xml)))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame(['EUR', 'USD', 'GBP'], array_map(static fn (Currency $currency): string => $currency->code, $quotes->currencies()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function documentsWithoutADay(): iterable
    {
        yield 'no day' => [self::HEAD.self::TAIL];
        yield 'only later days' => [self::HEAD.'<Cube time="2026-12-05"><Cube currency="USD" rate="1.1"/></Cube>'.self::TAIL];
        yield 'a day that does not exist' => [self::HEAD.'<Cube time="2026-02-30"><Cube currency="USD" rate="1.1"/></Cube>'.self::TAIL];
        yield 'another namespace' => ['<Envelope><Cube><Cube time="2026-12-04"><Cube currency="USD" rate="1.1"/></Cube></Cube></Envelope>'];
    }

    #[DataProvider('documentsWithoutADay')]
    public function testADocumentWithoutADayOnOrBeforeIsUnavailable(string $xml): void
    {
        $source = new EuropeanCentralBankRateSource(new MockHttpClient(new MockResponse($xml)));

        $this->expectException(RateUnavailable::class);
        $this->expectExceptionMessageIs('European Central Bank has no rate on or before 2026-12-04.');

        $source->quotes(new DateTimeImmutable('2026-12-04'));
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function failures(): iterable
    {
        yield 'a server error' => [new MockResponse('', ['http_code' => 500]), 'HTTP 500 returned for "https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml".'];
        yield 'not XML' => [new MockResponse('{"rates": []}'), 'the answer is not well-formed XML.'];
        yield 'empty' => [new MockResponse(''), 'the answer is not well-formed XML.'];
        yield 'a DTD' => [new MockResponse('<!DOCTYPE x [<!ENTITY a "b">]><x>&a;</x>'), 'the answer declares a DTD.'];
        yield 'a DTD in lower case' => [new MockResponse('<!doctype x><x/>'), 'the answer declares a DTD.'];
        yield 'a DTD in UTF-16' => [new MockResponse("\xFF\xFE".implode("\0", str_split('<!DOCTYPE x [<!ENTITY a "b">]><x>&a;</x>'))."\0"), 'the answer declares a DTD.'];
        yield 'too large' => [new MockResponse(self::HEAD.str_repeat(' ', 2_097_152).self::TAIL), 'the answer is larger than 2 MiB.'];
    }

    #[DataProvider('failures')]
    public function testASourceThatFailsIsUnavailable(MockResponse $response, string $reason): void
    {
        $source = new EuropeanCentralBankRateSource(new MockHttpClient($response));

        $this->expectException(RateUnavailable::class);
        $this->expectExceptionMessageIs('European Central Bank gave no usable rates: '.$reason);

        $source->quotes(new DateTimeImmutable('2026-12-04'));
    }

    public function testADocumentOfExactlyTheLimitIsRead(): void
    {
        $document = self::HEAD.'<Cube time="2026-12-04"><Cube currency="USD" rate="1.1"/></Cube>'.self::TAIL;
        $document .= str_repeat(' ', 2_097_152 - \strlen($document));

        $quotes = new EuropeanCentralBankRateSource(new MockHttpClient(new MockResponse($document)))->quotes(new DateTimeImmutable('2026-12-04'));

        self::assertSame('2026-12-04', $quotes->observedOn->format('Y-m-d'));
    }

    public function testAParseErrorLeavesNoLibxmlErrorBehind(): void
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $source = new EuropeanCentralBankRateSource(new MockHttpClient(new MockResponse('<a><b')));

        try {
            $source->quotes(new DateTimeImmutable('2026-12-04'));
            self::fail('The failure was not reported.');
        } catch (RateUnavailable $rateUnavailable) {
            self::assertInstanceOf(DOMException::class, $rateUnavailable->getPrevious());
            self::assertSame([], libxml_get_errors());
            self::assertTrue(libxml_use_internal_errors(false));
        } finally {
            libxml_use_internal_errors($previous);
        }
    }

    public function testTheCallersLibxmlSettingIsRestored(): void
    {
        $previous = libxml_use_internal_errors(false);
        $source = new EuropeanCentralBankRateSource(new MockHttpClient(new MockResponse('<a/>')));

        try {
            $source->quotes(new DateTimeImmutable('2026-12-04'));
            self::fail('A document without a day gave rates.');
        } catch (RateUnavailable) {
            self::assertFalse(libxml_use_internal_errors($previous));
        }
    }
}
