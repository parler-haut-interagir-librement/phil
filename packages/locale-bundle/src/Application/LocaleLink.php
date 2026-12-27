<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Phil\LocaleDimensions\Locale;

/**
 * The current page in one language, for a language switcher.
 */
final readonly class LocaleLink
{
    /**
     * @param string      $name      the language, written in itself
     * @param string      $tag       its BCP 47 tag, for `lang` and `hreflang`
     * @param string|null $url       the address of the page in the language; null when every language shares one, and the
     *                               switcher posts the choice instead
     * @param bool        $isCurrent whether the page is being read in it
     */
    public function __construct(
        public Locale $locale,
        public string $name,
        public string $tag,
        public ?string $url,
        public bool $isCurrent,
    ) {
    }
}
