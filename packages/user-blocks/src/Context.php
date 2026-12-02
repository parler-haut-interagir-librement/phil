<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

/**
 * Where a keyword filter applies: the member's feeds, the discussions they read — threads, comments, answers —, their
 * notifications, their direct messages, and the profiles they visit.
 */
enum Context: string
{
    case Feed = 'feed';
    case Discussion = 'discussion';
    case Notifications = 'notifications';
    case Messages = 'messages';
    case Profiles = 'profiles';
}
