<?php

declare(strict_types=1);

namespace Phil\EasyRead;

/**
 * Where a version stands. A draft is written and revised; once its checks pass or are justified it is submitted for
 * review; its reviews validate it or send it back to draft. A validated version gives way to the next validated one of
 * the same content, level and locale. A version withdrawn or superseded is kept, never deleted.
 */
enum Status: string
{
    case Draft = 'draft';
    case InReview = 'in-review';
    case Validated = 'validated';
    case Superseded = 'superseded';
    case Withdrawn = 'withdrawn';

    /**
     * Whether the version is over: superseded or withdrawn, it takes no further step.
     */
    public function isClosed(): bool
    {
        return self::Superseded === $this || self::Withdrawn === $this;
    }
}
