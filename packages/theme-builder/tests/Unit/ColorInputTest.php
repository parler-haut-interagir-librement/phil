<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\Exception\InvalidColorInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ColorInput::class)]
#[CoversClass(InvalidColorInput::class)]
final class ColorInputTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function readable(): iterable
    {
        // The reference values of OKLCH for the sRGB primaries.
        yield 'red, from a colour picker' => ['#ff0000', 'oklch(0.6280 0.2577 29.23)'];
        yield 'red, short, upper case and padded' => [' #F00 ', 'oklch(0.6280 0.2577 29.23)'];
        yield 'blue, whose hue comes out negative first' => ['#0000ff', 'oklch(0.4520 0.3132 264.05)'];
        yield 'a grey, its hue written as 0' => ['#808080', 'oklch(0.5999 0.0000 0.00)'];
        yield 'a grey on the linear part of the sRGB curve' => ['#0a0a0a', 'oklch(0.1448 0.0000 0.00)'];
        yield 'white' => ['#fff', 'oklch(1.0000 0.0000 0.00)'];
        yield 'black' => ['#000000', 'oklch(0.0000 0.0000 0.00)'];
        yield 'OKLCH typed by hand' => ['oklch(0.5 0.1 250)', 'oklch(0.5000 0.1000 250.00)'];
        yield 'OKLCH with a percentage and degrees' => ['OKLCH(62.5% 0.12 30deg)', 'oklch(0.6250 0.1200 30.00)'];
        yield 'OKLCH, opaque written out' => ['oklch(0.5 0.1 250 / 1)', 'oklch(0.5000 0.1000 250.00)'];
        yield 'OKLCH without chroma' => ['oklch(0.5 0 90)', 'oklch(0.5000 0.0000 0.00)'];
        yield 'a chroma under the grey threshold' => ['oklch(0.5 0.00004 120)', 'oklch(0.5000 0.0000 0.00)'];
        yield 'a chroma at the grey threshold keeps its hue' => ['oklch(0.5 0.00005 120)', 'oklch(0.5000 0.0001 120.00)'];
        yield 'the longest input read' => ['oklch(0.5'.str_repeat(' ', 47).'0.1 250)', 'oklch(0.5000 0.1000 250.00)'];
    }

    #[DataProvider('readable')]
    public function testReadsATypedColourAsTheOklchItIsWritten(string $input, string $expected): void
    {
        self::assertSame($expected, ColorInput::format(ColorInput::parse($input)));
    }

    public function testAShortHexadecimalColourDoublesEachDigit(): void
    {
        self::assertSame(ColorInput::format(ColorInput::parse('#11aa55')), ColorInput::format(ColorInput::parse('#1a5')));
    }

    public function testTheColourReadIsTheColourWritten(): void
    {
        $color = ColorInput::parse('#3584e4');

        self::assertSame(ColorInput::format($color), ColorInput::format(ColorInput::parse(ColorInput::format($color))));
        self::assertSame(0.6137, $color->lightness);
    }

    public function testEveryGreyAndEveryCornerOfSrgbReadsBack(): void
    {
        foreach (range(0, 255) as $level) {
            $hex = \sprintf('#%1$02x%1$02x%1$02x', $level);
            self::assertSame($hex, ColorInput::toHex(ColorInput::parse($hex)));
        }

        foreach (['00', '33', '80', 'ff'] as $red) {
            foreach (['00', '33', '80', 'ff'] as $green) {
                foreach (['00', '33', '80', 'ff'] as $blue) {
                    $written = ColorInput::format(ColorInput::parse('#'.$red.$green.$blue));
                    self::assertSame($written, ColorInput::format(ColorInput::parse($written)), 'A colour written is one that can be typed.');
                }
            }
        }
    }

    public function testReadsTheChannelsOfAScreen(): void
    {
        self::assertSame('#336699', ColorInput::toHex(ColorInput::fromSrgb(0.2, 0.4, 0.6)));
        self::assertSame('#00ff00', ColorInput::toHex(ColorInput::fromSrgb(-1.0, 2.0, 0.0)), 'A channel outside is clipped.');
        self::assertSame([0.0, 1.0], [ColorInput::toLinear(0.0), ColorInput::toLinear(1.0)]);
        self::assertEqualsWithDelta(0.2140, ColorInput::toLinear(0.5), 0.0001);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        $unreadable = 'The colour is neither "#rgb", "#rrggbb" nor "oklch(L C H)".';

        yield 'a colour name' => ['red', $unreadable];
        yield 'two hexadecimal digits' => ['#12', $unreadable];
        yield 'five hexadecimal digits' => ['#12345', $unreadable];
        yield 'eight hexadecimal digits' => ['#11223344', $unreadable];
        yield 'not hexadecimal' => ['#ggg', $unreadable];
        yield 'a trailing line' => ["#fff\nx", $unreadable];
        yield 'a leading text' => ['x#fff', $unreadable];
        yield 'another function' => ['rgb(1 2 3)', $unreadable];
        yield 'too long' => ['oklch(0.5'.str_repeat(' ', 48).'0.1 250)', $unreadable];
        yield 'a negative chroma' => ['oklch(0.5 -0.1 250)', $unreadable];
        yield 'translucent' => ['oklch(0.5 0.1 250 / 0.5)', 'The colour is translucent: its contrast depends on what lies under it, so it cannot be checked.'];
        yield 'too saturated for sRGB' => ['oklch(0.7 0.4 30)', 'The colour is outside the sRGB gamut: a screen would show another colour than the one checked.'];
        yield 'lighter than white' => ['oklch(1.2 0 0)', 'The colour is outside the sRGB gamut: a screen would show another colour than the one checked.'];
    }

    #[DataProvider('refused')]
    public function testRefusesAColourItCannotCheck(string $input, string $message): void
    {
        $this->expectExceptionObject(new InvalidColorInput($message));

        ColorInput::parse($input);
    }
}
