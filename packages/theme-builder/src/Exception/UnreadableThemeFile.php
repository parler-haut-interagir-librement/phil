<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Exception;

use InvalidArgumentException;

/**
 * A theme file that is not of its format, or too large to be a theme.
 */
final class UnreadableThemeFile extends InvalidArgumentException implements ThemeBuilderExceptionInterface
{
    public static function tooLarge(int $most): self
    {
        return new self(\sprintf('A theme file has %d bytes at most.', $most));
    }

    public static function notDtcg(): self
    {
        return new self('The file is not a design tokens file: it must hold one JSON object.');
    }

    public static function notShadcn(): self
    {
        return new self('The stylesheet is not a shadcn theme: it must declare custom properties in ":root" or ".dark".');
    }

    public static function tooManyTokens(int $most): self
    {
        return new self(\sprintf('A theme file has %d tokens at most.', $most));
    }
}
