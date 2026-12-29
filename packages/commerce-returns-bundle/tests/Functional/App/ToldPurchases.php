<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Functional\App;

use Phil\CommerceBundle\Domain\Event\OrderPurchased;

/**
 * Listens to the orders paid in full, as what grants courses, downloads and seats does.
 */
final class ToldPurchases
{
    /** @var list<string> */
    public array $orderNumbers = [];

    public function __invoke(OrderPurchased $event): void
    {
        $this->orderNumbers[] = $event->orderNumber;
    }
}
