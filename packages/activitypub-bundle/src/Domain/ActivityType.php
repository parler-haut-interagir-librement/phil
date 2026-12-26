<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain;

/**
 * The activities the bundle reads and writes. The others are refused, so that a type nobody handles is not taken for
 * accepted.
 */
enum ActivityType: string
{
    case Create = 'Create';
    case Update = 'Update';
    case Delete = 'Delete';
    case Follow = 'Follow';
    case Accept = 'Accept';
    case Reject = 'Reject';
    case Undo = 'Undo';
    case Announce = 'Announce';
    case Like = 'Like';
    case Dislike = 'Dislike';
    case Flag = 'Flag';
    case Block = 'Block';
}
