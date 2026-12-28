<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Phil\LocaleDimensions\Locale;

/**
 * Chooses the locale of the dates and numbers among those a served locale declares, by the region of the visitor.
 */
final readonly class LocaleFormats
{
    private function __construct()
    {
    }

    /**
     * The format of the first tag whose region has one, whatever its language: a visitor whose browser asks for
     * `en-CA` reads a French page with the dates of `fr_CA`. The first format declared when no region does.
     *
     * @param iterable<string> $tags
     */
    public static function choose(ServedLocale $served, iterable $tags): Locale
    {
        foreach ($tags as $tag) {
            $region = LanguageRange::tryFromString($tag)?->region;

            foreach ($served->formats as $format) {
                if (null !== $region && $region === $format->region) {
                    return $format;
                }
            }
        }

        return $served->formats[0];
    }
}
