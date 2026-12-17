<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application\Contract;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\DeliveryOption;

/**
 * The delivery methods an order may choose at checkout. `Infrastructure\Logistics\LogisticsDeliveryOptions` reads
 * those of `phil/commerce-logistics-bundle`, whose order processor charges the one chosen; without a source, checkout
 * has no delivery step.
 */
interface DeliveryOptionSource
{
    /**
     * @return list<DeliveryOption>
     */
    public function for(Order $order): array;
}
