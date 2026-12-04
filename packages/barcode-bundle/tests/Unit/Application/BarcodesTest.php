<?php

declare(strict_types=1);

namespace Phil\BarcodeBundle\Tests\Unit\Application;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Scanner\ScannerInput;
use Phil\Barcode\Symbology;
use Phil\BarcodeBundle\Application\Barcodes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Barcodes::class)]
final class BarcodesTest extends TestCase
{
    private const array DEFAULTS = ['module_width' => 0.33, 'bar_height' => null, 'quiet_zone' => null, 'text' => true, 'font_size' => null, 'dark' => '#000000', 'light' => '#ffffff'];

    public function testAnEan13ByDefault(): void
    {
        $svg = new Barcodes(self::DEFAULTS)->svg('4006381333931');

        self::assertStringContainsString('<title>EAN-13 4006381333931</title>', $svg);
        self::assertStringContainsString('width="37.29mm"', $svg);
        self::assertStringContainsString('<text', $svg);
    }

    public function testTheSymbologyByItsValueOrCase(): void
    {
        $barcodes = new Barcodes(self::DEFAULTS);

        self::assertStringContainsString('<title>GS1-128 (10)A</title>', $barcodes->svg('(10)A', 'GS1-128'));
        self::assertStringContainsString('<title>Code 128 A</title>', $barcodes->svg('A', Symbology::Code128));
        self::assertSame(Symbology::Isbn13, Barcodes::symbology('isbn13'));
        self::assertSame(Symbology::UpcE, Barcodes::symbology(Symbology::UpcE));
    }

    public function testAnUnknownSymbologyIsRefused(): void
    {
        $this->expectException(InvalidOption::class);
        $this->expectExceptionMessageIsOrContains('one of ean13, ean8, upca, upce, isbn10, isbn13, code128, gs1-128; got "qr"');
        Barcodes::symbology('qr');
    }

    public function testTheOptionsOfOneCodeOverrideTheDefaults(): void
    {
        $barcodes = new Barcodes([...self::DEFAULTS, 'dark' => '#123456', 'text' => false]);
        $svg = $barcodes->svg('96385074', 'ean8', ['module_width' => 1, 'bar_height' => 10, 'quiet_zone' => 0, 'title' => 'Rice', 'light' => '#abcdef']);

        self::assertStringContainsString('viewBox="0 0 67 10"', $svg);
        self::assertStringContainsString('<title>Rice</title>', $svg);
        self::assertStringContainsString('fill="#abcdef"', $svg);
        self::assertStringContainsString('fill="#123456"', $svg);
        self::assertStringNotContainsString('<text', $svg);
        self::assertStringContainsString('font-size="5"', $barcodes->svg('96385074', 'ean8', ['text' => true, 'font_size' => 5.0]));
        self::assertStringContainsString('<title>EAN-8 96385074</title>', $barcodes->svg('96385074', 'ean8', ['title' => 3]));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function badOptions(): iterable
    {
        yield 'an unknown option' => [['scale' => 2]];
        yield 'a module width as text' => [['module_width' => '0.3']];
        yield 'a bar height as text' => [['bar_height' => '10']];
        yield 'a font size as text' => [['font_size' => '2']];
        yield 'a quiet zone as a float' => [['quiet_zone' => 2.5]];
        yield 'a dark colour that is no text' => [['dark' => 0]];
        yield 'a light colour that is no text' => [['light' => null]];
        yield 'a module width out of range' => [['module_width' => 3]];
    }

    /**
     * @param array<string, mixed> $options
     */
    #[DataProvider('badOptions')]
    public function testABadOptionIsRefused(array $options): void
    {
        $this->expectException(InvalidOption::class);
        new Barcodes(self::DEFAULTS)->svg('4006381333931', 'ean13', $options);
    }

    public function testTheUnknownOptionsAreNamed(): void
    {
        $this->expectExceptionMessageIsOrContains('got scale, size');
        new Barcodes(self::DEFAULTS)->svg('4006381333931', 'ean13', ['scale' => 2, 'title' => 'x', 'size' => 1]);
    }

    public function testBadDataIsRefused(): void
    {
        $this->expectException(InvalidBarcode::class);
        new Barcodes(self::DEFAULTS)->svg('4006381333932');
    }

    public function testAScanIsReadWithTheConfiguredScanner(): void
    {
        $barcodes = new Barcodes(self::DEFAULTS, new ScannerInput('@', "\r", '~'));

        self::assertSame("10A\x1D21B", $barcodes->read("@10A~21B\r")->code);
        self::assertSame(Symbology::Ean13, new Barcodes(self::DEFAULTS)->read('4006381333931')->symbology);
    }

    public function testTheMessageListsTheOptions(): void
    {
        $this->expectExceptionMessageIsOrContains('The option of a barcode must be one of module_width, bar_height, quiet_zone, text, font_size, dark, light, title; got scale.');
        new Barcodes(self::DEFAULTS)->svg('4006381333931', 'ean13', ['scale' => 2]);
    }
}
