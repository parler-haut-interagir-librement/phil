<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Domain\Enum;

/**
 * Where a segment stands for whoever translates or reviews it. A target written like its source is told apart: kept so
 * on purpose, as a name is, or copied and never translated.
 */
enum Standing: string
{
    case Missing = 'missing';
    case Suggested = 'suggested';
    case Stale = 'stale';
    case Copied = 'copied';
    case Kept = 'kept';
    case Translated = 'translated';
    case Reviewed = 'reviewed';

    /**
     * Whether nobody has anything left to do: the target is written, and written differently from its source or kept
     * the same on purpose.
     */
    public function isSettled(): bool
    {
        return match ($this) {
            self::Kept, self::Translated, self::Reviewed => true,
            default => false,
        };
    }
}
