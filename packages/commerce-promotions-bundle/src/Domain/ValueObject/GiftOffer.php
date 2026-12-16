<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Domain\ValueObject;

/**
 * Units of a product a buy X, get Y still gives an order: those it owes, and those the stock lets the shop add. When
 * the stock falls short, the gift line takes what is left and the buyer is told; the order is never held back.
 */
final readonly class GiftOffer
{
    /**
     * @param string $promotion the code of the promotion that gives them
     * @param int    $owed      the units the promotion still gives, beyond those the order holds
     * @param int    $available the units the stock covers, `$owed` at most
     */
    public function __construct(
        public string $promotion,
        public string $sku,
        public int $owed,
        public int $available,
    ) {
    }

    /**
     * Whether the stock gives fewer units than the promotion: what to tell the buyer.
     */
    public function isShort(): bool
    {
        return $this->available < $this->owed;
    }
}
