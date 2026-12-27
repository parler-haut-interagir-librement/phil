<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Override;
use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationBundle\Application\SourceDocuments;
use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\Contract\DocumentProvider;
use Phil\TranslationUi\Domain\Exception\InvalidDocument;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

/**
 * Every content of the site to translate, from all the providers. It is also the `SourceDocuments` of
 * `phil/translation-bundle`, whose screen opens the same contents.
 */
final readonly class SiteDocuments implements SourceDocuments
{
    /** The most contents a site lists. */
    public const int MAX_DOCUMENTS = 10_000;

    /**
     * @param iterable<DocumentProvider> $providers
     */
    public function __construct(
        private iterable $providers,
        private TranslationPolicy $policy,
    ) {
    }

    #[Override]
    public function find(string $document): ?SourceDocument
    {
        return $this->get($document)?->source;
    }

    public function get(string $reference): ?SiteDocument
    {
        if (1 !== preg_match(SiteDocument::REFERENCE, $reference)) {
            return null;
        }

        foreach ($this->providers as $provider) {
            $document = $provider->find($reference);

            if ($document instanceof SiteDocument) {
                return $document->reference === $reference ? $document : throw InvalidDocument::because(\sprintf('The provider of document "%s" gave document "%s".', $reference, $document->reference));
            }
        }

        return null;
    }

    /**
     * The references of the contents the current user may translate into one of the languages at least.
     *
     * @return list<string>
     *
     * @throws InvalidDocument when a provider gives a reference that cannot be one
     */
    public function references(LanguageTag ...$languages): array
    {
        $references = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->references() as $reference) {
                SiteDocument::assertReference($reference);

                if (\count($references) >= self::MAX_DOCUMENTS) {
                    return array_values($references);
                }

                if (!isset($references['#'.$reference]) && array_any($languages, fn (LanguageTag $language): bool => $this->policy->canTranslate($reference, $language))) {
                    $references['#'.$reference] = $reference;
                }
            }
        }

        return array_values($references);
    }
}
