<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Exception;

use InvalidArgumentException;

/**
 * A colour typed by a person that the theme cannot take: unreadable, translucent or outside the sRGB gamut.
 */
final class InvalidColorInput extends InvalidArgumentException implements ThemeBuilderExceptionInterface
{
    public private(set) ColorProblem $problem = ColorProblem::Unreadable;

    public static function unreadable(): self
    {
        return new self('The colour is neither "#rgb", "#rrggbb" nor "oklch(L C H)".');
    }

    public static function translucent(): self
    {
        $refused = new self('The colour is translucent: its contrast depends on what lies under it, so it cannot be checked.');
        $refused->problem = ColorProblem::Translucent;

        return $refused;
    }

    public static function outsideSrgb(): self
    {
        $refused = new self('The colour is outside the sRGB gamut: a screen would show another colour than the one checked.');
        $refused->problem = ColorProblem::OutsideSrgb;

        return $refused;
    }
}
