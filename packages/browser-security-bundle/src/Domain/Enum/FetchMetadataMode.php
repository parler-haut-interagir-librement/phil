<?php

declare(strict_types=1);

namespace Phil\BrowserSecurityBundle\Domain\Enum;

/**
 * What becomes of a request the Fetch Metadata policy refuses.
 */
enum FetchMetadataMode: string
{
    /** Answered with 403 before the firewall reads it. */
    case Enforce = 'enforce';

    /** Logged and let through, to learn which pages other sites reach before enforcing. */
    case Observe = 'observe';
}
