<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Enum;

/**
 * What a member does in a forum that the policy may refuse.
 */
enum ForumAction: string
{
    case Read = 'read';

    case StartThread = 'start_thread';

    case Reply = 'reply';

    case Vote = 'vote';
}
