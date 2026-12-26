<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Format;

use Phil\ThemeBuilder\Exception\ColorProblem;

/**
 * Why a token of a file is left out of the theme read from it.
 */
enum SkipReason: string
{
    /** No sheet of the builder declares a property of that name. */
    case Unknown = 'unknown';

    /** Its type or the way its value is written is none of those read. */
    case Unsupported = 'unsupported';

    /** A colour outside sRGB: a screen would show another one than the one checked. */
    case OutsideSrgb = 'outside_srgb';

    /** A translucent colour where the theme has an opaque one: its contrast could not be checked. */
    case Translucent = 'translucent';

    /**
     * @internal
     */
    public static function of(ColorProblem $problem): self
    {
        return match ($problem) {
            ColorProblem::Unreadable => self::Unsupported,
            ColorProblem::Translucent => self::Translucent,
            ColorProblem::OutsideSrgb => self::OutsideSrgb,
        };
    }
}
