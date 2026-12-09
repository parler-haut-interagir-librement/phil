<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

/**
 * What `QuickOrderThrottle` counts: a paste, previewed or applied, or a scan.
 */
enum ThrottledAction: string
{
    case Paste = 'paste';
    case Scan = 'scan';
}
