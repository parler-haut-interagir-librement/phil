<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

/**
 * Why a purge keeps or removes a revision. The value is a stable name an application translates.
 */
enum PurgeReason: string
{
    /** Kept: it is the current one. */
    case Current = 'current';

    /** Kept: it was public. */
    case Published = 'published';

    /** Kept: a person named it. */
    case Labelled = 'labelled';

    /** Kept: a save of the editor on its own is not a draft, and has its own purge. */
    case Autosave = 'autosave';

    /** Kept: it is among the latest drafts. */
    case Recent = 'recent';

    /** Removed: the revision kept beside it holds the same text. */
    case Repeated = 'repeated';

    /** Removed: enough later drafts are kept. */
    case OverQuota = 'over-quota';

    public function keeps(): bool
    {
        return match ($this) {
            self::Current, self::Published, self::Labelled, self::Autosave, self::Recent => true,
            self::Repeated, self::OverQuota => false,
        };
    }
}
