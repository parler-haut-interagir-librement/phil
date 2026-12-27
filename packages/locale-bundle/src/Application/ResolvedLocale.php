<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Phil\LocaleDimensions\Locale;

/**
 * The language of a request: the locale its texts are translated into, the one its dates and numbers are written in,
 * and where the first came from.
 */
final readonly class ResolvedLocale
{
    /** The origin of a locale no source gave. */
    public const string DEFAULT = 'default';

    /**
     * @param string       $source               the name of the source that gave it, `default` when none did
     * @param list<string> $vary                 the request headers the choice depended on
     * @param bool         $awaitsAuthentication whether a source that ranks above this answer is still to be asked, once the
     *                                           firewall has run
     * @param bool         $isUnserved           whether the visitor asked for a language, and the site serves none of those
     *                                           they asked for
     */
    public function __construct(
        public Locale $locale,
        public Locale $formatting,
        public string $source,
        public array $vary = [],
        public bool $awaitsAuthentication = false,
        public bool $isUnserved = false,
    ) {
    }
}
