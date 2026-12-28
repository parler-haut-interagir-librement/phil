<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationBundle\Application\TranslationPolicy;
use Phil\TranslationBundle\Application\Translations;
use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationUi\Application\Contract\PageMode;
use Phil\Ujo\Document;

/**
 * The translated contents of the public pages. The application calls it in place of `Translations::translated()`: a
 * visitor gets the very same document, and a translator who turned the page mode on gets it with each of its texts
 * marked.
 */
final readonly class PageTranslations
{
    public function __construct(
        private Translations $translations,
        private UjoSegmenter $segmenter,
        private PageMarks $marks,
        private PageMode $mode,
        private TranslationPolicy $policy,
        private SiteDocuments $documents,
        private SiteLanguages $languages,
    ) {
    }

    public function translated(string $document, Document $source, LanguageTag $language): Document
    {
        if (!$this->isMarked($document, $language)) {
            return $this->translations->translated($document, $source, $language);
        }

        $usable = [];

        foreach ($this->translations->resolved($document, $language) as $segment) {
            if ($segment->isUsable()) {
                $usable[$segment->key] = $segment;
            }
        }

        $marked = [];

        foreach ($this->segmenter->segment($source) as $piece) {
            $segment = $usable[$piece->key] ?? null;
            $text = $segment instanceof Segment && $segment->fingerprint->equals(Fingerprint::of($piece->text)) ? (string) $segment->target : $piece->text;
            $marked[] = new Segment($piece->key, $piece->text, SegmentState::Translated, $this->marks->mark($document, $language, $piece->key, $text));
        }

        return $this->segmenter->assemble($source, $marked);
    }

    /**
     * Whether each text gets a link: only when the page it leads to exists. A content read in its own language, or that no
     * provider gives, has none.
     */
    private function isMarked(string $document, LanguageTag $language): bool
    {
        return $this->mode->isOn()
            && $this->languages->find($language->value) instanceof LanguageTag
            && $this->policy->canTranslate($document, $language)
            && true === $this->documents->get($document)?->isTranslatedInto($language);
    }
}
