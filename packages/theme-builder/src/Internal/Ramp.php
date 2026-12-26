<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Internal;

use Phil\ThemeBuilder\ColorInput;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Exception\InvalidColor;
use Phil\UxCss\Token\TokenSheet;

/**
 * @internal the thirteen tones of a hue, numbered by their lightness as in the palette of phil-ux. A tone keeps the hue
 *           of the colour and as much of its chroma as sRGB and the contrast rule of the palette leave it.
 */
final class Ramp
{
    /**
     * Each tone, and the share of the colour's chroma it asks for: less at both ends, where a tint has to stay quiet.
     */
    private const array TONES = [
        [5, 0.2], [10, 0.25], [15, 0.35], [20, 0.45], [30, 0.7], [40, 0.95], [50, 1.0],
        [60, 1.0], [70, 1.0], [80, 0.8], [90, 0.45], [95, 0.22], [99, 0.05],
    ];

    private function __construct()
    {
    }

    /**
     * @return array<string, string> the declarations, by property
     *
     * @throws InvalidColor
     */
    public static function of(string $hue, Oklch $color, TokenSheet $sheet): array
    {
        $others = [];

        foreach ($sheet->tones() as $tone) {
            if ($tone->hue !== $hue) {
                $others[] = [$tone->number, $tone->color->relativeLuminance()];
            }
        }

        $declarations = [];

        foreach (self::TONES as [$number, $share]) {
            $tone = self::tone($number, $color->chroma * $share, $color->hue, $others);
            $others[] = [$number, $tone->relativeLuminance()];
            $declarations[\sprintf('--phil-%s-%02d', $hue, $number)] = ColorInput::format($tone);
        }

        return $declarations;
    }

    /**
     * @param list<array{int, float}> $others the number and the luminance of the tones already there
     */
    private static function tone(int $number, float $chroma, float $hue, array $others): Oklch
    {
        foreach (range(1.0, 0.0, -0.05) as $share) {
            $tone = Gamut::fit($number / 100, $chroma * $share, $hue);

            if (self::holds($number, $tone->relativeLuminance(), $others)) {
                return $tone;
            }
        }

        return new Oklch($number / 100, 0.0, $hue);
    }

    /**
     * Two tones 50 apart reach 4.5:1, 40 apart 3:1, whatever their hues.
     *
     * @param list<array{int, float}> $others
     */
    private static function holds(int $number, float $luminance, array $others): bool
    {
        foreach ($others as [$other, $itsLuminance]) {
            $apart = abs($number - $other);

            if ($apart < 40) {
                continue;
            }

            $ratio = (max($luminance, $itsLuminance) + 0.05) / (min($luminance, $itsLuminance) + 0.05);

            if ($ratio < ($apart >= 50 ? ContrastRule::TEXT : ContrastRule::NON_TEXT)) {
                return false;
            }
        }

        return true;
    }
}
