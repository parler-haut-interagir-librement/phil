<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Sending;

/**
 * Where the endpoint of a target was found, in the order the recommendation reads them.
 */
enum DiscoveredBy: string
{
    case LinkHeader = 'link-header';
    case LinkElement = 'link-element';
    case AnchorElement = 'a-element';
}
