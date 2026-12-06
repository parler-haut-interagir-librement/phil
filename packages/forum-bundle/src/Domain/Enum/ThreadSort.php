<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Enum;

/**
 * The orders of the threads of a forum; the pinned threads come first in each.
 */
enum ThreadSort: string
{
    /** The latest reply first, or the latest thread when it has none. */
    case Latest = 'latest';

    /** The newest thread first. */
    case New = 'new';

    /** The most votes first. */
    case Top = 'top';

    /** The Hot key of phil/ranking: votes, decayed by age. */
    case Hot = 'hot';
}
