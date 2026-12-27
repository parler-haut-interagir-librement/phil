<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

/**
 * The page of this site a person came from, to go back to; never another site.
 */
final class LocalPath
{
    private const int MAX = 2000;

    private function __construct()
    {
    }

    /**
     * The path when it stays on this site, an empty text otherwise.
     */
    public static function of(string $path): string
    {
        return \strlen($path) <= self::MAX && 1 === preg_match('~^/(?![/\\\\])[^\x00-\x20\x7F\\\\]*$~D', $path) ? $path : '';
    }
}
