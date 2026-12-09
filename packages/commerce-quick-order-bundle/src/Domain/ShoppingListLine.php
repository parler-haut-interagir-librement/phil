<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * One line of a shopping list: what to buy and how many.
 */
final readonly class ShoppingListLine
{
    public function __construct(
        public SellableReference $reference,
        public int $quantity,
    ) {
    }
}
