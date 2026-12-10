<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Application;

use Phil\AbandonedCartBundle\Domain\WatchEnd;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;

/**
 * Ends the watch of a cart once its order is paid or cancelled, so that no reminder follows a purchase.
 */
final readonly class OrderEndListener
{
    public function __construct(
        private AbandonedCarts $carts,
    ) {
    }

    public function __invoke(OrderPurchased|OrderCancelled $event): void
    {
        $this->carts->end($event->orderNumber, $event instanceof OrderPurchased ? WatchEnd::Purchased : WatchEnd::Cancelled, $event->occurredAt());
    }
}
