<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Application\Port;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * Tells whether the buyer of a cart may know that a sellable exists. One whose sale is reserved to others is answered
 * exactly as a code nothing answers to. `Infrastructure\Catalog\CatalogAdmission` answers for the catalogue's products.
 */
interface BuyerAdmission
{
    public function admits(SellableReference $reference, Order $cart): bool;
}
