<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Application;

use Phil\TranslationUi\Domain\ValueObject\SegmentView;

/**
 * One page of a review queue, and where the next one starts.
 */
final readonly class QueuePage
{
    /**
     * @param list<SegmentView>    $views
     * @param array{int, int}|null $next  the content and the segment the next page starts at; `null` on the last page
     */
    public function __construct(
        public array $views,
        public ?array $next = null,
    ) {
    }
}
