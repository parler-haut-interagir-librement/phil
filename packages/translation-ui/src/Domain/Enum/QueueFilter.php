<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\Enum;

use Phil\TranslationUi\Domain\ValueObject\SegmentView;

/**
 * What the review queue of a language lists.
 */
enum QueueFilter: string
{
    /** Written by a translator, waiting for a reviewer. */
    case ToReview = 'to-review';
    /** Proposed by the memory, a machine or an import, accepted by nobody. */
    case Suggested = 'suggested';
    /** Written for a source that has changed since. */
    case Stale = 'stale';
    case Missing = 'missing';
    /** The same as the source, and nobody said it was on purpose. */
    case Copied = 'copied';
    /** Read by the public in another language than the one asked for. */
    case Fallback = 'fallback';

    public function accepts(SegmentView $view): bool
    {
        return match ($this) {
            self::ToReview => Standing::Translated === $view->standing,
            self::Suggested => Standing::Suggested === $view->standing,
            self::Stale => Standing::Stale === $view->standing,
            self::Missing => Standing::Missing === $view->standing,
            self::Copied => Standing::Copied === $view->standing,
            self::Fallback => $view->isFallback(),
        };
    }
}
