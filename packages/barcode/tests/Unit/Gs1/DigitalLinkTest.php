<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Gs1;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gs1\DigitalLink;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DigitalLink::class)]
final class DigitalLinkTest extends TestCase
{
    public function testTheGtinAndItsQualifiersAreReadFromThePath(): void
    {
        $link = DigitalLink::fromString('https://id.gs1.org/01/09506000134352/10/ABC%2F1/21/12345?17=261231&3103=000195&linkType=gs1:pip');

        self::assertSame('09506000134352', $link->gtin()?->value);
        self::assertSame('ABC/1', $link->elements->get('10'));
        self::assertSame('12345', $link->elements->get('21'));
        self::assertSame('261231', $link->elements->get('17'));
        self::assertSame('000195', $link->elements->get('3103'));
        self::assertSame('id.gs1.org', $link->url->host);
        self::assertSame('(01)09506000134352(10)ABC/1(21)12345(17)261231(3103)000195', $link->elements->humanReadable());
    }

    public function testThePublishersOwnSegmentsAreSkipped(): void
    {
        $link = DigitalLink::fromString('https://example.com/products/01/9506000134352');

        self::assertSame('09506000134352', $link->gtin()?->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function shortGtins(): iterable
    {
        yield 'GTIN-8' => ['96385074'];
        yield 'GTIN-12' => ['036000291452'];
        yield 'GTIN-13' => ['4006381333931'];
    }

    #[DataProvider('shortGtins')]
    public function testAShortGtinIsPaddedToFourteen(string $gtin): void
    {
        self::assertSame(str_pad($gtin, 14, '0', \STR_PAD_LEFT), DigitalLink::fromString('https://example.com/01/'.$gtin)->gtin()?->value);
    }

    public function testTheConvenienceNames(): void
    {
        $link = DigitalLink::fromString('https://example.com/gtin/09506000134352/cpv/2A/lot/L1/ser/S9');

        self::assertSame('2A', $link->elements->get('22'));
        self::assertSame('L1', $link->elements->get('10'));
        self::assertSame('S9', $link->elements->get('21'));
    }

    public function testAnotherPrimaryKeyHasNoGtin(): void
    {
        $link = DigitalLink::fromString('https://example.com/414/9506000000008');

        self::assertNull($link->gtin());
        self::assertSame('9506000000008', $link->elements->get('414'));
    }

    public function testAQueryKeyThatIsNoNumberIsThePublishers(): void
    {
        $link = DigitalLink::fromString('https://example.com/01/09506000134352?lang=fr&x&17=261231');

        self::assertCount(2, $link->elements->elements);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notLinks(): iterable
    {
        yield 'no address' => ['09506000134352'];
        yield 'an IP address' => ['https://192.168.0.1/01/09506000134352'];
        yield 'a user name' => ['https://user@example.com/01/09506000134352'];
        yield 'no primary key' => ['https://example.com/products/42'];
        yield 'a key without its value' => ['https://example.com/01'];
        yield 'a qualifier without its value' => ['https://example.com/01/09506000134352/10'];
        yield 'a wrong check digit' => ['https://example.com/01/09506000134353'];
        yield 'a GTIN of eleven digits' => ['https://example.com/01/03600029145'];
        yield 'an element out of format in the query' => ['https://example.com/01/09506000134352?17=2612'];
        yield 'an unknown identifier in the query' => ['https://example.com/01/09506000134352?89=1'];
        yield 'an identifier twice' => ['https://example.com/01/09506000134352/10/A?10=B'];
    }

    #[DataProvider('notLinks')]
    public function testANonLinkIsRefused(string $text): void
    {
        self::assertFalse(DigitalLink::isDigitalLink($text));
        $this->expectException(InvalidBarcode::class);
        DigitalLink::fromString($text);
    }

    public function testALinkIsRecognised(): void
    {
        self::assertTrue(DigitalLink::isDigitalLink('https://example.com/01/09506000134352'));
    }

    public function testThePathIsReadFromItsFirstPrimaryKey(): void
    {
        $link = DigitalLink::fromString('https://example.com/8004/ASSET1/01/09506000134352');

        self::assertSame("8004ASSET1\x1D0109506000134352", $link->elements->data());
    }

    public function testOnlyAGtinOfEightTwelveOrThirteenDigitsIsPadded(): void
    {
        // Ten digits whose last is their GS1 check digit are still no GTIN.
        $this->expectException(InvalidBarcode::class);
        DigitalLink::fromString('https://example.com/01/0950600015');
    }

    public function testAValueInTheQueryMayHoldAnEqualsSign(): void
    {
        self::assertSame('A=B', DigitalLink::fromString('https://example.com/01/09506000134352?10=A=B')->elements->get('10'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publishersKeys(): iterable
    {
        yield 'a letter first' => ['x17'];
        yield 'a letter last' => ['17x'];
        yield 'five digits' => ['17171'];
    }

    #[DataProvider('publishersKeys')]
    public function testAKeyOfTheQueryIsTwoToFourDigitsAndNothingElse(string $key): void
    {
        self::assertNull(DigitalLink::fromString('https://example.com/01/09506000134352?'.$key.'=261231')->elements->get('17'));
    }

    public function testTheMessageQuotesTheLink(): void
    {
        $this->expectExceptionMessageIsOrContains('The GS1 Digital Link must be a primary key and its value, then pairs of identifiers and values in its path; got "https://example.com/products/42".');
        DigitalLink::fromString('https://example.com/products/42');
    }
}
