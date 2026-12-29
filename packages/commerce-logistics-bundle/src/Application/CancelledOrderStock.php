<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application;

use Phil\CommerceBundle\Domain\Event\OrderCancelled;

/**
 * Gives back what an order still holds once it is cancelled, whether someone cancelled it, it expired unpaid or it was
 * forced to that state. The application's flush of the cancellation stores both.
 */
final readonly class CancelledOrderStock
{
    public function __construct(
        private Stock $stock,
    ) {
    }

    public function __invoke(OrderCancelled $event): void
    {
        $this->stock->release($event->orderNumber, $event->occurredAt());
    }
}
