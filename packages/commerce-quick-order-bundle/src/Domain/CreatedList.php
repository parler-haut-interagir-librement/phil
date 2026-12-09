<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Domain;

/**
 * A shopping list made from a cart, a past order or a preview, with what it left out: lines with option values, and
 * pasted lines that did not resolve.
 */
final readonly class CreatedList
{
    /**
     * @param list<string> $skipped the reference values or the codes left out, in their order
     */
    public function __construct(
        public ShoppingList $list,
        public array $skipped = [],
    ) {
    }
}
