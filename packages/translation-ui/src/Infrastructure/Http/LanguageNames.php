<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Locale;
use Phil\TranslationMemory\LanguageTag;

/**
 * The names of the languages, in the language of the page.
 */
final readonly class LanguageNames
{
    public function __construct(
        private string $locale,
    ) {
    }

    public function of(LanguageTag $language): string
    {
        $name = Locale::getDisplayName($language->value, $this->locale);

        return \is_string($name) ? $name : $language->value;
    }
}
