<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application;

use Collator;
use Phil\GlossaryBundle\Application\Matching\TermMatcher;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;

/**
 * A glossary ready to use: its entries in alphabetical order, and its matchers of the spellings that link and of the
 * spellings to correct, compiled once and kept together in the cache pool.
 */
final readonly class CompiledGlossary
{
    /**
     * @param list<GlossaryEntry> $entries
     */
    private function __construct(
        public array $entries,
        public TermMatcher $linking,
        public TermMatcher $correcting,
    ) {
    }

    /**
     * Sorts the entries in the alphabetical order of the locale; two labels that compare the same go by slug.
     *
     * @param list<GlossaryEntry> $entries
     */
    public static function compile(array $entries, string $locale): self
    {
        $collator = new Collator($locale);
        $labels = array_map(static fn (GlossaryEntry $entry): string => $collator->getSortKey($entry->label->text), $entries);
        $slugs = array_map(static fn (GlossaryEntry $entry): string => $entry->slug->value, $entries);
        $order = array_keys($entries);
        array_multisort($labels, \SORT_ASC, \SORT_STRING, $slugs, \SORT_ASC, \SORT_STRING, $order);
        $sorted = array_map(static fn (int $index): GlossaryEntry => $entries[$index], $order);

        return new self($sorted, TermMatcher::linking($sorted), TermMatcher::correcting($sorted));
    }

    public function entry(string $slug): ?GlossaryEntry
    {
        foreach ($this->entries as $entry) {
            if ($entry->slug->value === $slug) {
                return $entry;
            }
        }

        return null;
    }
}
