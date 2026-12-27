<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application\Event;

use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationUi\Domain\Enum\SegmentAction;

/**
 * Dispatched after a segment was changed from the pages of this package, once it is stored. The application may then
 * publish the content again or clear a cache.
 */
final readonly class SegmentChanged
{
    public function __construct(
        public string $document,
        public LanguageTag $language,
        public Segment $segment,
        public SegmentAction $action,
    ) {
    }
}
