<?php

declare(strict_types=1);

namespace Phil\Barcode\Render;

/**
 * Why a code may not scan once printed on a label.
 */
enum FitProblem: string
{
    /** The light margin on a side is narrower than the standard asks. */
    case QuietZoneTooNarrow = 'quiet_zone_too_narrow';
    /** The bars are shorter than the standard asks at that module width. */
    case BarsTooShort = 'bars_too_short';
    /** The module is narrower than a till's scanner is sure to read. */
    case ModuleTooNarrow = 'module_too_narrow';
    /** The code, quiet zones included, is wider than the label. */
    case TooWide = 'too_wide';
    /** The code, legend included, is taller than the label. */
    case TooTall = 'too_tall';
}
