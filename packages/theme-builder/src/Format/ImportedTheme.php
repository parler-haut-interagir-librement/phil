<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Format;

use Phil\ThemeBuilder\Theme;

/**
 * A theme read from a file, and what the file held that the theme does not.
 */
final readonly class ImportedTheme
{
    /**
     * @param array<string, SkipReason> $skipped by token, as the file names it
     */
    public function __construct(
        public Theme $theme,
        public array $skipped,
    ) {
    }
}
