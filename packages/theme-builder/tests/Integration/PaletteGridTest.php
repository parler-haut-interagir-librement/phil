<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Integration;

use Phil\ThemeBuilder\ColorInput;
use Phil\ThemeBuilder\ContrastTarget;
use Phil\ThemeBuilder\Internal\Gamut;
use Phil\ThemeBuilder\Tests\Unit\PhilUx;
use Phil\UxCss\Contrast\Violation;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Colours all around the circle, from nearly black to nearly white and from grey to vivid: whichever a person types, the
 * palette breaks no rule. Apart from the unit suite, for the time it takes.
 */
#[CoversNothing]
final class PaletteGridTest extends TestCase
{
    /**
     * @return iterable<string, array{int}>
     */
    public static function hues(): iterable
    {
        for ($hue = 0; $hue < 360; $hue += 15) {
            yield $hue.' degrees' => [$hue];
        }
    }

    #[DataProvider('hues')]
    public function testAPaletteOfThisHueBreaksNoRule(int $hue): void
    {
        $builder = PhilUx::builder();

        foreach ([[0.1, 0.03], [0.35, 0.3], [0.55, 0.12], [0.7, 0.3], [0.97, 0.05]] as $index => [$lightness, $chroma]) {
            $brand = ColorInput::format(Gamut::fit($lightness, $chroma, $hue));
            $accent = 0 === $index % 2 ? null : ColorInput::format(Gamut::fit(1 - $lightness, $chroma, $hue + 150));

            foreach (ContrastTarget::cases() as $target) {
                self::assertSame([], array_map(static fn (Violation $violation): string => $brand.' '.($accent ?? '').' '.$violation, $builder->palette($brand, $accent, $target)->theme->violations));
            }
        }
    }
}
