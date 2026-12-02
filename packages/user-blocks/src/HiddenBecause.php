<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

/**
 * Why a piece of content is hidden from a member, for their eyes only: they ignore its author, its group or one of its
 * domains, or one of their keyword filters hides it.
 */
enum HiddenBecause: string
{
    case Member = 'member';
    case Group = 'group';
    case Domain = 'domain';
    case Keyword = 'keyword';
}
