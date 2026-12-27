<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationMemory\Exception\InvalidLanguage;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;

/**
 * The languages the site is translated into.
 */
final readonly class SiteLanguages
{
    /** @var list<LanguageTag> */
    public array $all;

    /**
     * @param list<string> $languages BCP 47 tags, or locales: `fr-CA`, `fr_CA`
     *
     * @throws InvalidDocument when a language is not a tag, or none is given
     */
    public function __construct(array $languages)
    {
        $all = [];

        foreach ($languages as $language) {
            try {
                $tag = LanguageTag::fromLocale($language);
            } catch (InvalidLanguage $invalid) {
                throw new InvalidDocument(\sprintf('"%s" is not a language to translate into.', $language), previous: $invalid);
            }

            $all[$tag->value] = $tag;
        }

        if ([] === $all) {
            throw InvalidDocument::because('Name at least one language to translate into, in "phil_translation_ui.languages".');
        }

        $this->all = array_values($all);
    }

    /**
     * The language of a tag or a locale; `null` when the site is not translated into it.
     */
    public function find(string $language): ?LanguageTag
    {
        try {
            $tag = LanguageTag::fromLocale($language);
        } catch (InvalidLanguage) {
            return null;
        }

        return array_find($this->all, $tag->equals(...));
    }
}
