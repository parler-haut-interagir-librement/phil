<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationMemory\Check\Flags;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Phil\TranslationMemory\SegmentSync;
use Phil\TranslationMemory\SourceSegment;
use Phil\TranslationUi\Domain\ValueObject\DocumentReading;
use Phil\TranslationUi\Domain\ValueObject\SegmentView;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

/**
 * Reads the segments of a content in a language against its current source, without storing anything and without asking
 * the translation memory, so that a list of many contents stays light.
 */
final readonly class DocumentReader
{
    public function __construct(
        private Translations $translations,
        private UjoSegmenter $segmenter,
    ) {
    }

    public function read(SiteDocument $document, LanguageTag $language): DocumentReading
    {
        $pieces = $this->segmenter->segment($document->source->content);
        $records = $this->translations->records($document->reference, $language);
        $parents = $this->parents($document, $language, $pieces);
        $views = [];

        foreach ($this->current($records, $pieces) as $position => $segment) {
            $record = $records[$segment->key] ?? null;
            [$servedIn, $servedText] = $this->served($document, $language, $segment, $parents);
            $views[] = new SegmentView(
                $document,
                $language,
                $segment,
                $position,
                $servedIn,
                $servedText,
                $record instanceof SegmentRecord ? $record->flags() : new Flags(),
                $record instanceof SegmentRecord && $record->isMachine() && null !== $segment->target,
            );
        }

        return new DocumentReading($document, $language, $views);
    }

    /**
     * The stored segments of each language this one inherits from, nearest first.
     *
     * @param list<SourceSegment> $pieces
     *
     * @return list<array{LanguageTag, array<string, Segment>}>
     */
    private function parents(SiteDocument $document, LanguageTag $language, array $pieces): array
    {
        $parents = [];
        $parent = $this->translations->parentOf($language);

        while ($parent instanceof LanguageTag && !$parent->equals($document->source->language)) {
            $byKey = [];

            foreach ($this->current($this->translations->records($document->reference, $parent), $pieces) as $segment) {
                $byKey[$segment->key] = $segment;
            }

            $parents[] = [$parent, $byKey];
            $parent = $this->translations->parentOf($parent);
        }

        return $parents;
    }

    /**
     * @param array<string, SegmentRecord> $records
     * @param list<SourceSegment>          $pieces
     *
     * @return list<Segment>
     */
    private function current(array $records, array $pieces): array
    {
        return SegmentSync::sync(array_map(static fn (SegmentRecord $record): Segment => $record->segment(), array_values($records)), $pieces)->segments;
    }

    /**
     * The language and the text the public reads in place of a segment.
     *
     * @param list<array{LanguageTag, array<string, Segment>}> $parents
     *
     * @return array{LanguageTag, string}
     */
    private function served(SiteDocument $document, LanguageTag $language, Segment $segment, array $parents): array
    {
        if ($segment->isUsable()) {
            return [$language, (string) $segment->target];
        }

        foreach ($parents as [$parent, $segments]) {
            $inherited = $segments[$segment->key] ?? null;

            if ($inherited instanceof Segment && $inherited->isUsable()) {
                return [$parent, (string) $inherited->target];
            }
        }

        return [$document->source->language, $segment->source];
    }
}
