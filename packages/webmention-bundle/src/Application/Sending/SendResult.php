<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Sending;

use Phil\Url\Url;

/**
 * The sending of a mention to one target: what came of it, the endpoint and where it was found, and the status the
 * endpoint answered.
 */
final readonly class SendResult
{
    public function __construct(
        public Url $target,
        public SendOutcome $outcome,
        public ?Endpoint $endpoint = null,
        public ?int $status = null,
    ) {
    }
}
