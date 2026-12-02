<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

/**
 * What a restriction aims at: a member, a group where content is posted, or a domain — the host of a link, or of the
 * server an author comes from.
 */
enum TargetKind: string
{
    case Member = 'member';
    case Group = 'group';
    case Domain = 'domain';
}
