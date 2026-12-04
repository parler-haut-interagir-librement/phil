<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Render;

use Phil\Barcode\Barcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Render\PngRenderer;
use Phil\Barcode\Render\RenderOptions;
use Phil\Barcode\Symbology;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[CoversClass(PngRenderer::class)]
#[RequiresPhpExtension('gd')]
final class PngRendererTest extends TestCase
{
    public function testThePixelsAreTheModules(): void
    {
        $code = Barcode::of(Symbology::Ean8, '96385074');
        $renderer = new PngRenderer(new RenderOptions(0.254, 10.0, 2), 200);
        $png = $renderer->render($code);

        self::assertSame(2, $renderer->modulePixels());
        self::assertStringStartsWith("\x89PNG", $png);
        $image = imagecreatefromstring($png);
        self::assertNotFalse($image);
        self::assertSame((67 + 4) * 2, imagesx($image));
        self::assertSame(79, imagesy($image));

        $read = '';

        for ($x = 0; $x < imagesx($image); $x += 2) {
            $rgb = imagecolorsforindex($image, (int) imagecolorat($image, $x, 40));
            $read .= 0 === $rgb['red'] ? '1' : '0';
            self::assertSame($rgb, imagecolorsforindex($image, (int) imagecolorat($image, $x + 1, 78)));
        }

        self::assertSame('00'.$code->modules.'00', $read);
    }

    public function testTheColoursAreTheOptions(): void
    {
        $png = new PngRenderer(new RenderOptions(0.5, 5.0, 1, dark: '#102030', light: '#f0e0d0'), 72)->render(Barcode::of(Symbology::Code128, 'A'));
        $image = imagecreatefromstring($png);
        self::assertNotFalse($image);

        self::assertSame(['red' => 240, 'green' => 224, 'blue' => 208, 'alpha' => 0], imagecolorsforindex($image, (int) imagecolorat($image, 0, 0)));
        self::assertSame(['red' => 16, 'green' => 32, 'blue' => 48, 'alpha' => 0], imagecolorsforindex($image, (int) imagecolorat($image, imagesx($image) - 2, imagesy($image) - 1)));
    }

    public function testAModuleIsOnePixelAtLeast(): void
    {
        self::assertSame(1, new PngRenderer(new RenderOptions(0.1), 72)->modulePixels());
        self::assertSame(4, new PngRenderer(new RenderOptions(0.33), 300)->modulePixels());
        self::assertSame(38, new PngRenderer(new RenderOptions(0.4), 2400)->modulePixels());
        self::assertTrue(PngRenderer::isAvailable());
    }

    public function testTheResolutionIsBounded(): void
    {
        self::assertSame(1, new PngRenderer(new RenderOptions(0.1), 72)->modulePixels());

        $cases = 0;
        $refused = 0;

        foreach ([71, 2401] as $dpi) {
            ++$cases;

            try {
                new PngRenderer(dpi: $dpi);
            } catch (InvalidOption) {
                ++$refused;
            }
        }

        self::assertSame($cases, $refused);
    }

    public function testTheImageIsBounded(): void
    {
        $renderer = new PngRenderer(new RenderOptions(2.0, 200.0), 2400);
        $tall = imagecreatefromstring(new PngRenderer(new RenderOptions(0.1, 200.0, 0), 2400)->render(Barcode::of(Symbology::Ean8, '96385074')));
        self::assertNotFalse($tall);
        self::assertSame(18898, imagesy($tall));
        self::assertSame(67 * 9, imagesx($tall));

        $this->expectException(InvalidOption::class);
        $this->expectExceptionMessageIsOrContains('at most 20000 pixels wide');
        $renderer->render(Barcode::of(Symbology::Code128, str_repeat('A', 9)));
    }

    public function testTheBarsFillTheImageFromItsTopRow(): void
    {
        $image = imagecreatefromstring(new PngRenderer(new RenderOptions(0.254, 10.0, 2), 200)->render(Barcode::of(Symbology::Ean8, '96385074')));
        self::assertNotFalse($image);

        // The first bar starts after a quiet zone of two modules of two pixels.
        self::assertSame(0, imagecolorsforindex($image, (int) imagecolorat($image, 4, 0))['red']);
        self::assertSame(255, imagecolorsforindex($image, (int) imagecolorat($image, 3, 0))['red']);
    }

    public function testTheHeightIsRoundedToTheNearestPixel(): void
    {
        // 5 mm at 72 dpi are 14.17 pixels; 200 mm at 300 dpi, the default resolution, 2362.2 pixels.
        $low = imagecreatefromstring(new PngRenderer(new RenderOptions(0.5, 5.0, 1), 72)->render(Barcode::of(Symbology::Code128, 'A')));
        $high = imagecreatefromstring(new PngRenderer(new RenderOptions(0.33, 200.0, 1))->render(Barcode::of(Symbology::Code128, 'A')));
        self::assertNotFalse($low);
        self::assertNotFalse($high);

        self::assertSame(14, imagesy($low));
        self::assertSame(2362, imagesy($high));
    }

    public function testAnImageOfTheWidestSizeIsDrawn(): void
    {
        // 125 modules of 160 pixels: an EAN-8 with quiet zones of 29 modules at 2400 dpi.
        $renderer = new PngRenderer(new RenderOptions(1.6933, 2.0, 29), 2400);
        $image = imagecreatefromstring($renderer->render(Barcode::of(Symbology::Ean8, '96385074')));
        self::assertNotFalse($image);

        self::assertSame(160, $renderer->modulePixels());
        self::assertSame(PngRenderer::MAX_WIDTH, imagesx($image));
    }

    public function testTheMessageSaysTheWidth(): void
    {
        $this->expectException(InvalidOption::class);
        $this->expectExceptionMessageIsOrContains('The width of a PNG must be at most 20000 pixels wide; got 20320.');
        new PngRenderer(new RenderOptions(1.6933, 2.0, 30), 2400)->render(Barcode::of(Symbology::Ean8, '96385074'));
    }
}
