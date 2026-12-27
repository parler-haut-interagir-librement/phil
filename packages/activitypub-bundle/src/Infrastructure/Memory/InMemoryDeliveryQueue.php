<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use Phil\ActivitypubBundle\Application\Contract\DeliveryQueue;
use Phil\ActivitypubBundle\Application\Delivery\Delivery;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Keeps the deliveries without sending them, for the tests of an application.
 */
final class InMemoryDeliveryQueue implements DeliveryQueue, ResetInterface
{
    /** @var list<Delivery> */
    public private(set) array $deliveries = [];

    public function enqueue(Delivery $delivery): void
    {
        $this->deliveries[] = $delivery;
    }

    public function reset(): void
    {
        $this->deliveries = [];
    }
}
