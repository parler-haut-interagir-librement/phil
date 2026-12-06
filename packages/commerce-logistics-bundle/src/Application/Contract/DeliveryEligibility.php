<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Application\Contract;

use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceLogisticsBundle\Domain\Model\DeliveryMethod;

/**
 * Whether an order line rules a delivery method out: a figurine that needs a box takes the envelope away, a
 * fragile print the cheapest parcel. `DeliveryOptions` offers a method only when no line that ships is excluded from
 * it, and names the lines that exclude each method withdrawn; once the line leaves the cart, the method comes back.
 * With none, every method serving the order is offered.
 *
 * A module answers for the lines and methods it knows, and `false` for every other. A service implementing it is
 * tagged `phil_commerce_logistics.delivery_eligibility` by autoconfiguration.
 */
interface DeliveryEligibility
{
    public function excludes(DeliveryMethod $method, OrderLine $line): bool;
}
