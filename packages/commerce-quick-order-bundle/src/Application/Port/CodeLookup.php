<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Application\Port;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * Tells what answers to a code typed, pasted or scanned: a SKU, a GTIN, an ISBN. `Infrastructure\Catalog\CatalogCodeLookup`
 * answers for the catalogue's products; an application that sells other things gives its own.
 */
interface CodeLookup
{
    /**
     * @param string $code 1 to 128 visible ASCII characters
     * @param Order  $cart the cart asked for, whose buyer is never told of a sellable reserved to others
     *
     * @return list<SellableReference> none when nothing answers, several when the buyer must choose
     */
    public function candidatesFor(string $code, Order $cart): array;
}
