<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Http;

use Closure;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\Segmentation\UjoSegmenter;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationUi\Application\MarkedSegment;
use Phil\TranslationUi\Application\PageMarks;
use Phil\TranslationUi\Domain\ValueObject\DocumentReading;
use Phil\TranslationUi\Infrastructure\Html\MarkedHtml;
use Phil\Ujo\Ujo;

/**
 * Draws a content in a language as it will be once every target is accepted, each text with a link to its translation.
 */
final readonly class DocumentPreview
{
    public function __construct(
        private UjoSegmenter $segmenter,
        private ?Ujo $ujo = null,
    ) {
    }

    /**
     * @param Closure(MarkedSegment): string $url
     * @param Closure(string): string        $label
     * @param string                         $highlighted the key of the segment to highlight, or an empty text
     */
    public function html(DocumentReading $reading, Closure $url, Closure $label, string $hiddenTitle, string $highlighted): string
    {
        // Marks of its own: those of the page around it are another matter.
        $marks = new PageMarks();
        $segments = [];

        foreach ($reading->views as $view) {
            $text = $marks->mark($reading->document->reference, $reading->language, $view->segment->key, $view->segment->target ?? $view->servedText);
            $segments[] = new Segment($view->segment->key, $view->segment->source, SegmentState::Translated, $text);
        }

        return MarkedHtml::link(($this->ujo ?? new Ujo())->toHtml($this->segmenter->assemble($reading->document->source->content, $segments)), $marks->all(), $url, $label, $hiddenTitle, $highlighted);
    }
}
