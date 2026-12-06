<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Enum;

/**
 * Whether members see a thread or a post: a moderator hides it, and shows it again.
 */
enum Visibility: string
{
    case Visible = 'visible';

    case Hidden = 'hidden';
}
