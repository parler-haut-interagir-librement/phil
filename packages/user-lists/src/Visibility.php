<?php

declare(strict_types=1);

namespace Phil\UserLists;

/**
 * Who sees a list: its owner alone, or anyone who has its address.
 */
enum Visibility: string
{
    /** The owner alone sees the list and its members: the default. */
    case Private = 'private';

    /** Anyone who has the list's address sees it and its members, signed in or not; the owner alone changes it. */
    case Shared = 'shared';
}
