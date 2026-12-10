<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Application\Contract;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\Money\Money;

/**
 * The price struck through beside a line's unit price, from which the receipt says what the customer saves: the
 * application answers from its catalogue — `StruckPrices` of phil/commerce-catalog-bundle, which strikes only a price
 * the shop actually charged.
 *
 * `RegisterCheckout` asks it once the cart is placed and keeps the saving with the sale; without it, nothing is saved.
 */
interface ReferencePrices
{
    /**
     * The reference price of one unit, in the line's currency and on the same footing as its unit price — taxes
     * included when the session's prices include them —, or `null` when the line strikes no price through.
     */
    public function referenceUnitPrice(OrderLine $line, Order $order): ?Money;
}
