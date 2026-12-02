<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application\Schema;

use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\Spelling;

/**
 * The schema.org description of a glossary page, as JSON-LD: a `DefinedTermSet` whose terms are `DefinedTerm`s with
 * their name, description, other names and address. The JSON escapes `<`, `>`, `&` and quotes, so that it is safe
 * inside a `<script type="application/ld+json">` element.
 */
final readonly class DefinedTermSet
{
    /**
     * @param list<GlossaryEntry>        $entries
     * @param array<string, string|null> $urls    the address of each term, by slug
     */
    public static function jsonLd(array $entries, string $name, ?string $url = null, ?string $locale = null, array $urls = []): string
    {
        $terms = [];

        foreach ($entries as $entry) {
            $alternates = array_map(static fn (Spelling $form): string => $form->text, $entry->forms);

            if (null !== $entry->expansion) {
                $alternates[] = $entry->expansion->text;
            }

            $terms[] = array_filter([
                '@type' => 'DefinedTerm',
                '@id' => $urls[$entry->slug->value] ?? null,
                'name' => $entry->label->text,
                'alternateName' => [] === $alternates ? null : $alternates,
                'description' => $entry->definition,
                'termCode' => $entry->slug->value,
            ], static fn (mixed $value): bool => null !== $value);
        }

        return json_encode(array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'DefinedTermSet',
            '@id' => $url,
            'name' => $name,
            'inLanguage' => null === $locale ? null : str_replace('_', '-', $locale),
            'hasDefinedTerm' => $terms,
        ], static fn (mixed $value): bool => null !== $value), \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR);
    }
}
