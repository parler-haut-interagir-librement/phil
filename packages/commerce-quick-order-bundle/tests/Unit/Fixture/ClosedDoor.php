<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceQuickOrderBundle\Application\Port\BuyerAdmission;

/**
 * Admits everyone to everything, but to the products a test reserves: those are for the customer `member` only.
 */
final class ClosedDoor implements BuyerAdmission
{
    /** @var array<string, true> */
    private array $reserved = [];

    public function reserve(string $sku): void
    {
        $this->reserved[$sku] = true;
    }

    #[Override]
    public function admits(SellableReference $reference, Order $cart): bool
    {
        return !isset($this->reserved[$reference->id]) || 'member' === $cart->customer();
    }
}
