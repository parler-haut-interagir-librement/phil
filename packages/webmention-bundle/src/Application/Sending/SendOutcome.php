<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Sending;

/**
 * What came of a sending: accepted by the endpoint (2xx), no endpoint found, refused by the endpoint (another status),
 * or no answer from it.
 */
enum SendOutcome: string
{
    case Accepted = 'accepted';
    case NoEndpoint = 'no-endpoint';
    case Refused = 'refused';
    case Failed = 'failed';
}
