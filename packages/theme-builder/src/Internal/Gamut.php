<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Internal;

use Phil\UxCss\Color\Oklch;

/**
 * @internal colours brought inside sRGB by lowering their chroma alone, and rounded to the digits the theme writes
 */
final class Gamut
{
    /** No chroma of sRGB reaches 0.4096, 2 to the power 12 in ten thousandths. */
    private const int LARGEST_POWER = 11;

    private function __construct()
    {
    }

    public static function fit(float $lightness, float $chroma, float $hue): Oklch
    {
        $lightness = round(max(0.0, min(1.0, $lightness)), 4);
        $hue = fmod(round(fmod(fmod($hue, 360) + 360, 360), 2), 360);
        $asked = (int) floor(max(0.0, $chroma) * 10000 + 0.000001);

        if (self::color($lightness, $asked, $hue)->isInSrgbGamut()) {
            return self::color($lightness, $asked, $hue);
        }

        $inside = 0;

        foreach (range(self::LARGEST_POWER, 0) as $power) {
            $larger = $inside + 2 ** $power;

            if (self::color($lightness, $larger, $hue)->isInSrgbGamut()) {
                $inside = $larger;
            }
        }

        return self::color($lightness, $inside, $hue);
    }

    /**
     * @param int $chroma in ten thousandths, the last digit written
     */
    private static function color(float $lightness, int $chroma, float $hue): Oklch
    {
        return new Oklch($lightness, $chroma / 10000, $hue);
    }
}
