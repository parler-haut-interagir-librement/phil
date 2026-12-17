<?php

declare(strict_types=1);

namespace Phil\ContentTemplates;

/**
 * The checks of a name a template writes between braces: 1 to 4 names of lower-case letters, digits or `_`, each
 * starting with a letter and at most 64 bytes, joined by dots.
 *
 * @internal
 */
final class Path
{
    public const string PATTERN = '[a-z][a-z0-9_]{0,63}(?:\.[a-z][a-z0-9_]{0,63}){0,3}';

    private function __construct()
    {
    }

    public static function isValid(string $path): bool
    {
        return 1 === preg_match('/^'.self::PATTERN.'$/D', $path);
    }
}
