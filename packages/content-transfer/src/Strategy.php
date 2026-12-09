<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

/**
 * What the target site does with an item the roots point to, chosen by kind or by item (see `Rules`). The roots are
 * always copied.
 */
enum Strategy: string
{
    /**
     * The item comes along: created on the target site, or updated if the target site received it before. Its own
     * references are followed.
     */
    case Copy = 'copy';

    /**
     * The item is one the target site already has, such as an author or a term: the links point to it there. If the
     * target site has none, the item is missing and its links are reported. Its references are not followed.
     */
    case Attach = 'attach';

    /**
     * As `Attach`, but an item the target site does not have is copied.
     */
    case AttachOrCopy = 'attach-or-copy';

    /**
     * The item stays behind: the links to it are reported. Its references are not followed.
     */
    case Skip = 'skip';
}
