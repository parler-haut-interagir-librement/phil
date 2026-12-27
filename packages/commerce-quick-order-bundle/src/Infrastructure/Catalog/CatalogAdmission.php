<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Infrastructure\Catalog;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\ReservedSales;
use Phil\CommerceQuickOrderBundle\Application\Port\BuyerAdmission;

/**
 * Admits the buyers the catalogue's reserved sales admit, by the rule its `ReservedSales` applies when the cart is
 * reviewed: the cart's customer and customer group, against the audiences `ProductAccess` reads.
 */
final readonly class CatalogAdmission implements BuyerAdmission
{
    /**
     * @param ReservedSales|null $sales none when the application sells without the catalogue: nothing is reserved
     */
    public function __construct(
        private ?ReservedSales $sales,
    ) {
    }

    #[Override]
    public function admits(SellableReference $reference, Order $cart): bool
    {
        return $this->sales?->covers($reference, 1, $cart) ?? true;
    }
}
