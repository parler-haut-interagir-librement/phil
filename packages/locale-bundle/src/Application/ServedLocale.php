<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Phil\LocaleDimensions\Locale;

/**
 * A locale the site is translated into, and what goes with it.
 */
final readonly class ServedLocale
{
    /**
     * @param non-empty-list<Locale> $formats the locales its dates, numbers and prices may be written in, the usual one first
     * @param string|null            $host    the host that serves it, when each language has its own
     * @param string                 $name    the language, written in itself
     */
    public function __construct(
        public Locale $locale,
        public array $formats,
        public ?string $host,
        public string $name,
    ) {
    }
}
