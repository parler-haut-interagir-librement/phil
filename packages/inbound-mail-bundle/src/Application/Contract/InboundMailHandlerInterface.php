<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Application\Contract;

use Phil\InboundMailBundle\Application\Delivery;

/**
 * What a route does with its messages: creates a comment, a ticket, a post, a reply in a thread.
 *
 * A message may be handed twice — a worker stopped before the end, a delivery retried after an exception —: the handler
 * creates its content once per message key. An exception it throws leaves the message in the store, to process again.
 */
interface InboundMailHandlerInterface
{
    public function handle(Delivery $delivery): void;
}
