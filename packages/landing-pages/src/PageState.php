<?php

declare(strict_types=1);

namespace Phil\LandingPages;

/**
 * Where a page stands in its schedule at a given moment.
 */
enum PageState: string
{
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Expired = 'expired';
}
