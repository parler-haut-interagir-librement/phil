<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Contract;

use Phil\ActivitypubBundle\Application\Delivery\Delivery;

/**
 * Where the deliveries wait for the Deliverer, so that a slow or dead server never holds the request that published.
 */
interface DeliveryQueue
{
    public function enqueue(Delivery $delivery): void;
}
