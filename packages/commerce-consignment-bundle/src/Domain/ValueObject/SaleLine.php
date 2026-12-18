<?php

declare(strict_types=1);

namespace Phil\CommerceConsignmentBundle\Domain\ValueObject;

use Phil\Money\Money;

/**
 * The units of one sale taken from one layer: whose they were, what they left the shop, at what price, and the terms
 * agreed with their consignor for that layer — null for the shop's own units.
 */
final readonly class SaleLine
{
    public function __construct(
        public string $layer,
        public string $location,
        public Owner $owner,
        public int $quantity,
        public Margin $margin,
        public Money $unitPrice,
        public ?ConsignmentTerms $terms,
    ) {
    }
}
