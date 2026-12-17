<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;

/**
 * A browser's cart and the order it names, read together.
 */
final readonly class ActiveCart
{
    public function __construct(
        public Cart $cart,
        public Order $order,
    ) {
    }
}
