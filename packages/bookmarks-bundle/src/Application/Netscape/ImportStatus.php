<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Netscape;

/**
 * What an import does with one link of the file.
 */
enum ImportStatus: string
{
    /** Bookmarked by the import. */
    case New = 'new';

    /** Left as it is: the member already keeps its target. */
    case Kept = 'kept';

    /** Left out: an earlier link of the file leads to the same target. */
    case Repeated = 'repeated';

    /** Left out: the application has no target for its address. */
    case Unlinked = 'unlinked';

    /** Left out: its type is not bookmarked, or the policy refuses it to the member. */
    case Refused = 'refused';
}
