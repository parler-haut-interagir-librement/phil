<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Exception;

use Phil\UxCss\Contrast\Violation;
use RuntimeException;

/**
 * A theme asked for its stylesheet while one of its pairs breaks the contrast rule.
 */
final class InaccessibleTheme extends RuntimeException implements ThemeBuilderExceptionInterface
{
    /**
     * @param non-empty-list<Violation> $violations
     */
    public static function because(array $violations): self
    {
        return new self('The theme breaks the contrast rule: '.implode('; ', $violations).'.');
    }
}
