<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Routing;

/**
 * The route a message took: the recipient it matched, and the sub-address of that recipient, if any.
 */
final readonly class RouteMatch
{
    public function __construct(
        public Route $route,
        public string $recipient,
        public ?string $subaddress = null,
    ) {
    }
}
