<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder;

use Phil\UxCss\Contrast\ContrastRule;

/**
 * The contrast the texts of a generated palette must reach on their backgrounds.
 */
enum ContrastTarget: string
{
    /** 4.5:1, WCAG 2.2 success criterion 1.4.3: the least the contrast rule of phil-ux accepts. */
    case AA = 'AA';

    /** 7:1, success criterion 1.4.6. */
    case AAA = 'AAA';

    public function ratio(): float
    {
        return match ($this) {
            self::AA => ContrastRule::TEXT,
            self::AAA => 7.0,
        };
    }
}
