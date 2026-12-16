<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Helpdesk;

/**
 * A reply was filed in a request by its subject alone, its threading headers lost: the request is only probably the
 * right one, and the help desk may show it so, for an agent to move the answer when two requests share a subject.
 */
final readonly class RequestFoundBySubject
{
    public function __construct(
        public string $key,
        public string $conversation,
    ) {
    }
}
