<?php

declare(strict_types=1);

namespace Phil\PageProtection;

/**
 * What a protection guards on a page, each gesture with its own protection and level, as MediaWiki does: editing,
 * moving (renaming), deleting, and creating a page under a title that does not exist yet. Reading stays with
 * `phil/content-access`.
 */
enum Gesture: string
{
    case Edit = 'edit';
    case Move = 'move';
    case Delete = 'delete';
    case Create = 'create';

    /**
     * Whether a protection of this gesture may cascade to the pages the protected page includes: editing only.
     */
    public function cascades(): bool
    {
        return self::Edit === $this;
    }
}
