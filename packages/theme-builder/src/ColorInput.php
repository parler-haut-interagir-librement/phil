<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\ThemeBuilder\Exception\InvalidColorInput;
use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Exception\InvalidColor;

/**
 * A colour typed by a person, from a colour picker (`#rrggbb`) or by hand (`#rgb`, `oklch(L C H)`), read as the OKLCH
 * colour the theme writes: rounded to the digits written, so the colour checked is the colour served.
 */
final class ColorInput
{
    /**
     * Longer than any colour this reads; the bound keeps a pasted text out of the patterns.
     */
    private const int MAX_LENGTH = 64;

    /**
     * Below this chroma the hue of a grey is noise from the conversion, written as 0.
     */
    private const float ACHROMATIC = 0.00005;

    /**
     * How far outside sRGB the digits written may carry a colour of its edge, on a linear channel: `#ff0000` is
     * `oklch(0.6280 0.2577 29.23)`, whose red is 1.0002.
     */
    private const float GAMUT_TOLERANCE = 0.0005;

    private function __construct()
    {
    }

    /**
     * @throws InvalidColorInput
     */
    public static function parse(string $input): Oklch
    {
        $input = strtolower(trim($input));

        if (\strlen($input) > self::MAX_LENGTH) {
            throw InvalidColorInput::unreadable();
        }

        if (1 === preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $input, $parts)) {
            return self::fromHex($parts[1]);
        }

        try {
            $color = Oklch::fromCss($input);
        } catch (InvalidColor) {
            throw InvalidColorInput::unreadable();
        }

        // CSS clamps a negative chroma to 0; read as typed it would turn the hue around instead.
        if ($color->chroma < 0) {
            throw InvalidColorInput::unreadable();
        }

        if (1.0 !== $color->alpha) {
            throw InvalidColorInput::translucent();
        }

        // A lightness outside 0…1 lands here too: it has no sRGB colour.
        if (!$color->isInSrgbGamut(self::GAMUT_TOLERANCE)) {
            throw InvalidColorInput::outsideSrgb();
        }

        return self::rounded($color->lightness, $color->chroma, $color->hue);
    }

    /**
     * How the theme writes a colour: four decimals of lightness and chroma, two of hue.
     */
    public static function format(Oklch $color): string
    {
        return \sprintf('oklch(%.4F %.4F %.2F)', $color->lightness, $color->chroma, $color->hue);
    }

    /**
     * The colour as `#rrggbb`, for the colour well of a browser; a channel outside sRGB is clipped.
     */
    public static function toHex(Oklch $color): string
    {
        $hex = '#';

        foreach ($color->toLinearSrgb() as $channel) {
            $channel = max(0.0, min(1.0, $channel));
            $encoded = $channel <= 0.0031308 ? 12.92 * $channel : 1.055 * $channel ** (1 / 2.4) - 0.055;
            $hex .= \sprintf('%02x', (int) round($encoded * 255));
        }

        return $hex;
    }

    /**
     * The colour of three sRGB channels from 0 to 1, rounded as every colour of a theme; a channel outside is clipped.
     * To OKLab by the matrices of its published definition, then to polar OKLCH.
     */
    public static function fromSrgb(float $red, float $green, float $blue): Oklch
    {
        [$red, $green, $blue] = array_map(
            static fn (float $channel): float => self::toLinear(max(0.0, min(1.0, $channel))),
            [$red, $green, $blue],
        );

        $l = (0.4122214708 * $red + 0.5363325363 * $green + 0.0514459929 * $blue) ** (1 / 3);
        $m = (0.2119034982 * $red + 0.6806995451 * $green + 0.1073969566 * $blue) ** (1 / 3);
        $s = (0.0883024619 * $red + 0.2817188376 * $green + 0.6299787005 * $blue) ** (1 / 3);

        $lightness = 0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s;
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $b = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return self::rounded($lightness, hypot($a, $b), fmod(rad2deg(atan2($b, $a)) + 360, 360));
    }

    private static function fromHex(string $hex): Oklch
    {
        if (3 === \strlen($hex)) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        [$red, $green, $blue] = array_map(static fn (string $pair): float => hexdec($pair) / 255, str_split($hex, 2));

        return self::fromSrgb($red, $green, $blue);
    }

    /**
     * @internal the sRGB transfer function undone, IEC 61966-2-1
     */
    public static function toLinear(float $channel): float
    {
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }

    private static function rounded(float $lightness, float $chroma, float $hue): Oklch
    {
        if ($chroma < self::ACHROMATIC) {
            $chroma = 0.0;
            $hue = 0.0;
        }

        return Oklch::fromCss(self::format(new Oklch($lightness, $chroma, $hue)));
    }
}
