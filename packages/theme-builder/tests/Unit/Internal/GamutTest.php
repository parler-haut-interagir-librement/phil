<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Internal;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\Internal\Gamut;
use Phil\UxCss\Color\Oklch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Gamut::class)]
final class GamutTest extends TestCase
{
    /**
     * @return iterable<string, array{float, float, float, string}>
     */
    public static function colors(): iterable
    {
        yield 'inside, kept' => [0.5, 0.1, 250.0, 'oklch(0.5000 0.1000 250.00)'];
        yield 'the chroma is rounded down' => [0.5, 0.12349, 30.0, 'oklch(0.5000 0.1234 30.00)'];
        yield 'a chroma of four digits is not lowered by the noise of a float' => [0.5, 0.0003, 30.0, 'oklch(0.5000 0.0003 30.00)'];
        yield 'the lightness and the hue are rounded' => [0.50006, 0.05, 30.006, 'oklch(0.5001 0.0500 30.01)'];
        yield 'a whole turn is no turn' => [0.5, 0.05, 360.0, 'oklch(0.5000 0.0500 0.00)'];
        yield 'a hue that rounds to a whole turn' => [0.5, 0.05, 359.999, 'oklch(0.5000 0.0500 0.00)'];
        yield 'a negative hue' => [0.5, 0.05, -10.0, 'oklch(0.5000 0.0500 350.00)'];
        yield 'two turns back' => [0.5, 0.05, -730.0, 'oklch(0.5000 0.0500 350.00)'];
        yield 'a negative chroma' => [0.5, -0.1, 30.0, 'oklch(0.5000 0.0000 30.00)'];
        yield 'too light' => [1.2, 0.0, 0.0, 'oklch(1.0000 0.0000 0.00)'];
        yield 'too dark' => [-0.2, 0.0, 0.0, 'oklch(0.0000 0.0000 0.00)'];
        yield 'outside, its chroma lowered' => [0.5, 0.4, 30.0, 'oklch(0.5000 0.2007 30.00)'];
    }

    #[DataProvider('colors')]
    public function testBringsAColourInside(float $lightness, float $chroma, float $hue, string $expected): void
    {
        self::assertSame($expected, ColorInput::format(Gamut::fit($lightness, $chroma, $hue)));
    }

    public function testTheColourIsTheOneWritten(): void
    {
        $color = Gamut::fit(0.50006, 0.05129, 30.006);

        self::assertSame([0.5001, 0.0512, 30.01], [$color->lightness, $color->chroma, $color->hue]);
    }

    public function testKeepsAllTheChromaSrgbHas(): void
    {
        for ($hue = 0; $hue < 360; $hue += 15) {
            foreach ([0.05, 0.3, 0.6, 0.9, 0.99] as $lightness) {
                $color = Gamut::fit($lightness, 0.5, $hue);

                self::assertTrue($color->isInSrgbGamut(), ColorInput::format($color));
                self::assertFalse(new Oklch($lightness, $color->chroma + 0.0001, $hue)->isInSrgbGamut(), ColorInput::format($color));
            }
        }
    }
}
