<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Phil\TranslationUi\Application\TextMarks;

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
     * The path when it stays on this site, an empty text otherwise. One with a mark would be another path once the page is
     * finished.
     */
    public static function of(string $path): string
    {
        return \strlen($path) <= self::MAX && !TextMarks::isIn($path) && 1 === preg_match('~^/(?![/\\\\])[^\x00-\x20\x7F\\\\]*$~D', $path) ? $path : '';
    }
}
