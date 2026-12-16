<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

/**
 * Where a link stands at a moment.
 */
enum ShareLinkStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
