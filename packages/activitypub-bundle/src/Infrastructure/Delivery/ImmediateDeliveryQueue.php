<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Delivery;

use Phil\ActivitypubBundle\Application\Contract\DeliveryQueue;
use Phil\ActivitypubBundle\Application\Delivery\Deliverer;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;

/**
 * Delivers at once, within the request, and does not try again: for a small site with few followers, that runs no
 * Messenger worker.
 */
final readonly class ImmediateDeliveryQueue implements DeliveryQueue
{
    public function __construct(
        private Deliverer $deliverer,
    ) {
    }

    public function enqueue(Delivery $delivery): void
    {
        $this->deliverer->deliver($delivery);
    }
}
