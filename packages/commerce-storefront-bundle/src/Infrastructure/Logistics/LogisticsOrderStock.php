<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Logistics;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceLogisticsBundle\Application\OrderReservations;
use Phil\CommerceStorefrontBundle\Application\Contract\OrderStock;

/**
 * The stock of `phil/commerce-logistics-bundle`, reserved as the order is placed; the module gives it back itself when
 * the order is cancelled or expires.
 */
final readonly class LogisticsOrderStock implements OrderStock
{
    public function __construct(
        private OrderReservations $reservations,
    ) {
    }

    #[Override]
    public function lock(Order $order): void
    {
        $this->reservations->lock($order);
    }

    #[Override]
    public function reserve(Order $order, DateTimeImmutable $at): void
    {
        $this->reservations->reserve($order, $at);
    }
}
