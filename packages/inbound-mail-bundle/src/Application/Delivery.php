<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Application;

use Phil\InboundMailBundle\Domain\InboundMessage;
use Phil\InboundMailBundle\Domain\Reason;
use Phil\InboundMailBundle\Domain\Routing\RouteMatch;

/**
 * A message handed to its route's handler: the message, the route it took, and whether it waits for a moderator, with
 * the reasons. A held message is created as held — a draft nobody sees, an entry of the moderation queue —, never
 * published.
 */
final readonly class Delivery
{
    /**
     * @param list<Reason> $reasons empty when the message is not held
     */
    public function __construct(
        public InboundMessage $message,
        public RouteMatch $route,
        public bool $held,
        public array $reasons = [],
    ) {
    }
}
