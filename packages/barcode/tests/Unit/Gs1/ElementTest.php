<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Gs1;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gs1\Element;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Element::class)]
final class ElementTest extends TestCase
{
    public function testAnElementKnowsItsIdentifierAndLegend(): void
    {
        $element = new Element('17', '261231');

        self::assertSame('17', $element->code());
        self::assertSame('USE BY or EXPIRY', $element->identifier->title);
        self::assertSame('261231', $element->value);
        self::assertSame('(17)261231', $element->humanReadable());
        self::assertNull($element->decimal());
        self::assertNull($element->currency());
    }

    public function testAnUnknownIdentifierIsRefused(): void
    {
        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('The GS1 application identifier must be one the package knows; got "89".');
        new Element('89', '1');
    }

    public function testAValueOutOfFormatIsRefused(): void
    {
        $this->expectException(InvalidBarcode::class);
        new Element('17', '2612');
    }

    public function testTheDecimalOfAMeasure(): void
    {
        self::assertSame('1.250', new Element('3103', '001250')->decimal());
        self::assertSame('0.005', new Element('3103', '000005')->decimal());
        self::assertSame('0.000', new Element('3103', '000000')->decimal());
        self::assertSame('1250', new Element('3100', '001250')->decimal());
        self::assertSame('0', new Element('3100', '000000')->decimal());
        self::assertSame('0.01250', new Element('3105', '001250')->decimal());
        self::assertSame('12.50', new Element('3922', '1250')->decimal());
        self::assertSame('12.5', new Element('3941', '0125')->decimal());
    }

    public function testTheAmountAndCurrencyOfAPriceWithItsCurrency(): void
    {
        $price = new Element('3932', '1240001999');

        self::assertSame('124', $price->currency());
        self::assertSame('19.99', $price->decimal());
        self::assertSame('978', new Element('3910', '97815')->currency());
        self::assertSame('15', new Element('3910', '97815')->decimal());
        self::assertNull(new Element('3922', '1999')->currency());
    }
}
