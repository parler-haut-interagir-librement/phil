<?php

declare(strict_types=1);

namespace Phil\CommercePosBundle\Tests\Unit\Support;

use Override;
use Phil\CommerceBundle\Application\Contract\SellableStock;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;

/**
 * What is left of the products it tracks; any other is always covered.
 */
final readonly class StockRoom implements SellableStock
{
    /**
     * @param array<string, int> $left product => units
     */
    public function __construct(
        private array $left,
    ) {
    }

    #[Override]
    public function covers(SellableReference $reference, int $quantity, Order $order): bool
    {
        return $quantity <= ($this->left[$reference->id] ?? $quantity);
    }
}
