<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit;

use Phil\Barcode\Exception\BarcodeException;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidBarcode::class)]
#[CoversClass(InvalidOption::class)]
final class InvalidBarcodeTest extends TestCase
{
    public function testTheInputIsQuotedCutAndEscaped(): void
    {
        self::assertSame('"abc"', InvalidBarcode::quote('abc'));
        self::assertSame('"a\x1Db\x0A\x7F"', InvalidBarcode::quote("a\x1Db\n\x7F"));
        self::assertSame('"'.str_repeat('a', 64).'"', InvalidBarcode::quote(str_repeat('a', 64)));
        self::assertSame('"'.str_repeat('a', 64).'…"', InvalidBarcode::quote(str_repeat('a', 65)));
    }

    public function testTheMessages(): void
    {
        self::assertSame('The GTIN must be digits; got "x".', InvalidBarcode::of('GTIN', 'digits', 'x')->getMessage());
        self::assertSame('The check digit of the GTIN "12" is wrong: 3 was expected.', InvalidBarcode::checkDigit('GTIN', '12', '3')->getMessage());
        self::assertSame('The scale must be from 1 to 2; got 3.', InvalidOption::of('scale', 'from 1 to 2', '3')->getMessage());
        self::assertInstanceOf(BarcodeException::class, InvalidBarcode::of('a', 'b', 'c'));
        self::assertInstanceOf(BarcodeException::class, InvalidOption::of('a', 'b', 'c'));
    }

    public function testALongInputIsCutAfterItsSixtyFourthCharacter(): void
    {
        self::assertSame('"'.str_repeat('a', 63).'b…"', InvalidBarcode::quote(str_repeat('a', 63).'bc'));
        self::assertSame('"x'.str_repeat('a', 63).'…"', InvalidBarcode::quote('x'.str_repeat('a', 64)));
    }
}
