<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\ContrastColor;
use Phil\UxCss\Contrast\ContrastRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContrastColor::class)]
final class ContrastColorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function backgrounds(): iterable
    {
        yield 'white' => ['#ffffff', ContrastColor::BLACK];
        yield 'black' => ['#000000', ContrastColor::WHITE];
        yield 'a dark blue' => ['#1a5fb4', ContrastColor::WHITE];
        yield 'a red' => ['#ff0000', ContrastColor::BLACK];
        yield 'a yellow' => ['#f5c211', ContrastColor::BLACK];
        // Relative luminance 0.178 and 0.181, on either side of where white and black contrast the same.
        yield 'just below the middle grey' => ['#757575', ContrastColor::WHITE];
        yield 'just above the middle grey' => ['#767676', ContrastColor::BLACK];
    }

    #[DataProvider('backgrounds')]
    public function testGivesWhiteOrBlackWhicheverContrastsMore(string $background, string $expected): void
    {
        $color = ContrastColor::against(ColorInput::parse($background));

        self::assertSame(ColorInput::format(ColorInput::parse($expected)), ColorInput::format($color));
        self::assertGreaterThanOrEqual(ContrastRule::TEXT, $color->contrastWith(ColorInput::parse($background)));
    }
}
