<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gtin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Gtin::class)]
final class GtinTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function gtins(): iterable
    {
        yield 'GTIN-8' => ['96385074', '00000096385074', 8];
        yield 'GTIN-12' => ['036000291452', '00036000291452', 12];
        yield 'GTIN-13' => ['4006381333931', '04006381333931', 13];
        yield 'GTIN-14' => ['10614141000019', '10614141000019', 14];
    }

    #[DataProvider('gtins')]
    public function testAGtinIsNormalisedToFourteenDigitsAndKeepsItsText(string $digits, string $gtin14, int $length): void
    {
        $gtin = Gtin::fromString($digits);

        self::assertSame($gtin14, $gtin->value);
        self::assertSame($gtin14, $gtin->toGtin14());
        self::assertSame($digits, $gtin->scanned);
        self::assertSame($length, $gtin->length);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notGtins(): iterable
    {
        yield 'seven digits' => ['9638507'];
        yield 'nine digits' => ['963850741'];
        yield 'eleven digits' => ['03600029145'];
        yield 'fifteen digits' => ['106141410000190'];
        yield 'a letter' => ['400638133393A'];
        yield 'a line feed' => ["96385074\n"];
        yield 'a wrong check digit' => ['4006381333932'];
    }

    #[DataProvider('notGtins')]
    public function testANonGtinIsRefused(string $text): void
    {
        $this->expectException(InvalidBarcode::class);
        Gtin::fromString($text);
    }

    public function testAWrongCheckDigitSaysTheRightOne(): void
    {
        $this->expectExceptionMessageIsOrContains('The check digit of the GTIN "4006381333932" is wrong: 1 was expected.');
        Gtin::fromString('4006381333932');
    }

    public function testAGtinIsCompletedWithItsCheckDigit(): void
    {
        self::assertSame('4006381333931', Gtin::complete('400638133393')->scanned);
        self::assertSame('96385074', Gtin::complete('9638507')->scanned);
        self::assertSame('036000291452', Gtin::complete('03600029145')->scanned);
        self::assertSame('10614141000019', Gtin::complete('1061414100001')->scanned);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notIncomplete(): iterable
    {
        yield 'eight digits' => ['96385074'];
        yield 'six digits' => ['963850'];
        yield 'fourteen digits' => ['10614141000019'];
        yield 'a line feed' => ["9638507\n"];
    }

    #[DataProvider('notIncomplete')]
    public function testCompletingNeedsTheDigitsOfAGtinLessOne(string $text): void
    {
        $this->expectException(InvalidBarcode::class);
        Gtin::complete($text);
    }

    public function testTheUpcEAndTheUpcAOfAnArticleAreEqualAndKeepTheirText(): void
    {
        $short = Gtin::fromUpcE('04252614');
        $long = Gtin::fromString('042100005264');

        self::assertTrue($short->equals($long));
        self::assertTrue($long->equals($short));
        self::assertSame('04252614', $short->scanned);
        self::assertSame('042100005264', $long->scanned);
        self::assertSame(12, $short->length);
        self::assertSame('00042100005264', $short->value);
        self::assertSame('04252614', $long->toUpcE());
        self::assertSame('04252614', $short->toUpcE());
        self::assertFalse($short->equals(Gtin::fromString('4006381333931')));
    }

    public function testTheOtherForms(): void
    {
        $upcA = Gtin::fromString('036000291452');

        self::assertSame('0036000291452', $upcA->toEan13());
        self::assertSame('036000291452', $upcA->toUpcA());
        self::assertNull($upcA->toEan8());
        self::assertNull($upcA->toUpcE());

        $ean13 = Gtin::fromString('4006381333931');
        self::assertSame('4006381333931', $ean13->toEan13());
        self::assertNull($ean13->toUpcA());

        $gtin14 = Gtin::fromString('10614141000019');
        self::assertNull($gtin14->toEan13());
        self::assertNull($gtin14->toUpcA());
        self::assertNull($gtin14->toUpcE());

        $ean8 = Gtin::fromString('96385074');
        self::assertSame('96385074', $ean8->toEan8());
        self::assertSame('0000096385074', $ean8->toEan13());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function circulation(): iterable
    {
        yield 'EAN-13 prefix 20' => ['2000000000015', true];
        yield 'EAN-13 prefix 21' => ['2100000000005', true];
        yield 'EAN-13 prefix 02' => ['0200000000011', true];
        yield 'EAN-13 prefix 30' => ['3000000000007', false];
        yield 'EAN-13 prefix 40' => ['4006381333931', false];
        yield 'UPC-A number system 2' => ['212345678930', true];
        yield 'UPC-A number system 0' => ['036000291452', false];
        yield 'EAN-8 starting with 0' => ['02000008', true];
        yield 'EAN-8 starting with 2' => ['22000002', true];
        yield 'EAN-8 starting with 1' => ['12000005', false];
        yield 'GTIN-14 of indicator 1' => ['10614141000019', false];
    }

    #[DataProvider('circulation')]
    public function testRestrictedCirculationNumbers(string $digits, bool $restricted): void
    {
        self::assertSame($restricted, Gtin::fromString($digits)->isRestrictedCirculation());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wholeTexts(): iterable
    {
        yield 'thirteen digits after a letter' => ['fromString', 'A4006381333931'];
        yield 'fifteen digits' => ['fromString', '400638133393100'];
        yield 'thirteen digits and a line feed' => ['fromString', "4006381333931\n"];
        yield 'a letter' => ['fromString', '400638133393A'];
        yield 'twelve digits after a letter to complete' => ['complete', 'A400638133393'];
        yield 'fourteen digits to complete' => ['complete', '40063813339310'];
        yield 'twelve digits and a line feed to complete' => ['complete', "400638133393\n"];
        yield 'a letter to complete' => ['complete', '40063813339A'];
    }

    #[DataProvider('wholeTexts')]
    public function testTheWholeTextIsDigitsOfTheRightLength(string $reader, string $text): void
    {
        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('fromString' === $reader ? 'The GTIN must be 8, 12, 13 or 14 digits; got ' : 'The GTIN without its check digit must be 7, 11, 12 or 13 digits; got ');

        'fromString' === $reader ? Gtin::fromString($text) : Gtin::complete($text);
    }

    public function testTheCheckDigitExpectedLeavesTheWrongOneOut(): void
    {
        $this->expectExceptionMessageIsOrContains('The check digit of the GTIN "036000291453" is wrong: 2 was expected.');
        Gtin::fromString('036000291453');
    }
}
