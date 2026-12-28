<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\ValueObject;

use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;

/**
 * A content of the site, or the messages of one domain, as the pages list it: its reference, its source, whether the
 * public already reads it, and the languages it is meant for.
 */
final readonly class SiteDocument
{
    /** The reference of a document, which is a part of the addresses of `phil/translation-bundle`. */
    public const string REFERENCE = '/^[A-Za-z0-9_.:-]{1,255}$/D';

    /**
     * @param list<LanguageTag>|null $languages the languages the content is published in, its own left out or not; `null` for
     *                                          every language of the site
     *
     * @throws InvalidDocument when the reference is not 1 to 255 letters, digits, `_`, `.`, `:` or `-`
     */
    public function __construct(
        public string $reference,
        public SourceDocument $source,
        public bool $isPublished = true,
        public ?array $languages = null,
    ) {
        self::assertReference($reference);
    }

    /**
     * @throws InvalidDocument
     */
    public static function assertReference(string $reference): void
    {
        if (1 !== preg_match(self::REFERENCE, $reference)) {
            throw InvalidDocument::because('A document is referred to by 1 to 255 letters, digits, "_", ".", ":" or "-".');
        }
    }

    public function title(): string
    {
        return '' === $this->source->title ? $this->reference : $this->source->title;
    }

    /**
     * Whether the content is translated into a language: another one than its own, among those it is meant for.
     */
    public function isTranslatedInto(LanguageTag $language): bool
    {
        return !$language->equals($this->source->language)
            && (null === $this->languages || array_any($this->languages, $language->equals(...)));
    }

    /**
     * Whether the content is written in a language, whatever the region: a `fr-CA` content is written in French.
     */
    public function isWrittenIn(LanguageTag $language): bool
    {
        return self::primary($this->source->language) === self::primary($language);
    }

    /**
     * The language without its script or region: `fr` for `fr-CA`.
     */
    public static function primary(LanguageTag $language): string
    {
        return explode('-', $language->value)[0];
    }
}
