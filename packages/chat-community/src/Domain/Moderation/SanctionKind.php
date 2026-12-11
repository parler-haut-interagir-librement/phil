<?php

declare(strict_types=1);

namespace Phil\ChatCommunity\Domain\Moderation;

enum SanctionKind: string
{
    /** The member reads but cannot write, react or speak until the end. */
    case Timeout = 'timeout';
}
