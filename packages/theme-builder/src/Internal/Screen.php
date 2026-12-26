<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Internal;

use Phil\ThemeBuilder\ColorInput;
use Phil\UxCss\Color\Oklch;

/**
 * @internal the contrast of two colours on a screen of 8 bits a channel. A colour chosen at 4.5:1 exactly may be shown,
 *           and measured by the tools that audit a page, at 4.49:1.
 */
final class Screen
{
    private function __construct()
    {
    }

    /**
     * The lower of the contrast of the colours and of that of the pixels.
     */
    public static function contrast(Oklch $color, Oklch $other): float
    {
        $luminance = self::luminance($color);
        $itsLuminance = self::luminance($other);

        return min($color->contrastWith($other), (max($luminance, $itsLuminance) + 0.05) / (min($luminance, $itsLuminance) + 0.05));
    }

    private static function luminance(Oklch $color): float
    {
        [$red, $green, $blue] = array_map(static fn (string $pair): float => ColorInput::toLinear(hexdec($pair) / 255), str_split(substr(ColorInput::toHex($color), 1), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }
}
