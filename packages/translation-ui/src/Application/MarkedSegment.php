<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationMemory\LanguageTag;

/**
 * The segment a marked text of the page comes from.
 */
final readonly class MarkedSegment
{
    /**
     * @param string $excerpt the first words of the text, which name the link to its translation
     */
    public function __construct(
        public string $document,
        public LanguageTag $language,
        public string $key,
        public string $excerpt,
    ) {
    }
}
