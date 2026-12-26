<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\UxCss\Color\Oklch;

/**
 * What CSS `contrast-color()` gives for a background (CSS Color 5): white or black, whichever contrasts more, white on
 * a tie. Computed here rather than left to the browser, so the pair served is the pair `ContrastRule` checked.
 *
 * One of the two always reaches 4.5:1: the lowest the better of them can reach is about 4.58:1, on a background of
 * relative luminance 0.179.
 */
final class ContrastColor
{
    public const string WHITE = 'oklch(1 0 0)';

    public const string BLACK = 'oklch(0 0 0)';

    private function __construct()
    {
    }

    public static function against(Oklch $background): Oklch
    {
        $white = Oklch::fromCss(self::WHITE);
        $black = Oklch::fromCss(self::BLACK);

        return $white->contrastWith($background) >= $black->contrastWith($background) ? $white : $black;
    }
}
