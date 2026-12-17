<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Domain\Enum;

/**
 * What a member, or a visitor for reading, does in a wiki that the policy may refuse.
 */
enum WikiAction: string
{
    /** Reads a page, its history and its comparisons. */
    case Read = 'read';

    /** Creates a page. */
    case Create = 'create';

    /** Revises a page that is not protected, or restores one of its revisions. */
    case Edit = 'edit';

    /** Revises a protected page. */
    case EditProtected = 'edit_protected';

    /** Renames a page, or moves it in the tree. */
    case Move = 'move';

    /** Deletes a page with its revisions. */
    case Delete = 'delete';

    /** Protects a page, or lifts its protection. */
    case Protect = 'protect';

    /** Erases one revision of a page, its content never read again. */
    case EraseRevision = 'erase_revision';
}
