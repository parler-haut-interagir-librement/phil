<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

use Phil\ReleaseNotes\Exception\InvalidReleaseNote;

/**
 * The locales notes are written in, as phil/migration writes them: a language, and maybe a region — "fr" or "fr_CA".
 *
 * @internal
 */
final class Locale
{
    private function __construct()
    {
    }

    /**
     * @throws InvalidReleaseNote
     */
    public static function check(string $locale): string
    {
        if (1 !== preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/D', $locale)) {
            throw InvalidReleaseNote::because(\sprintf('A locale is a language, and maybe a region: "fr" or "fr_CA"; "%s" is not.', mb_substr($locale, 0, 40)));
        }

        return $locale;
    }
}
