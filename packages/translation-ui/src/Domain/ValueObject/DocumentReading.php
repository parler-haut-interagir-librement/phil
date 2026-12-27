<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\ValueObject;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Domain\Enum\Standing;

/**
 * Every segment of a content in a language, in the order of its source.
 */
final readonly class DocumentReading
{
    /**
     * @param list<SegmentView> $views
     */
    public function __construct(
        public SiteDocument $document,
        public LanguageTag $language,
        public array $views,
    ) {
    }

    public function find(string $key): ?SegmentView
    {
        return array_find($this->views, static fn (SegmentView $view): bool => $view->segment->key === $key);
    }

    public function total(): int
    {
        return \count($this->views);
    }

    public function count(Standing $standing): int
    {
        return \count(array_filter($this->views, static fn (SegmentView $view): bool => $view->standing === $standing));
    }

    /**
     * The segments with nothing left to do in the language itself.
     */
    public function settled(): int
    {
        return \count(array_filter($this->views, static fn (SegmentView $view): bool => $view->standing->isSettled()));
    }

    /**
     * The settled share, as a whole percentage rounded down; 100 for a content without words.
     */
    public function percent(): int
    {
        return [] === $this->views ? 100 : intdiv(100 * $this->settled(), $this->total());
    }

    /**
     * The segments the public reads in the language itself.
     */
    public function own(): int
    {
        return $this->total() - \count(array_filter($this->views, static fn (SegmentView $view): bool => $view->isFallback()));
    }

    /**
     * The segments the public reads in the parent of the language: `fr` in place of `fr-CA`.
     */
    public function inherited(): int
    {
        return \count(array_filter($this->views, fn (SegmentView $view): bool => $view->isFallback() && SiteDocument::primary($view->servedIn) === SiteDocument::primary($this->language)));
    }

    /**
     * The segments the public reads in an altogether different language.
     */
    public function foreign(): int
    {
        return $this->total() - $this->own() - $this->inherited();
    }
}
