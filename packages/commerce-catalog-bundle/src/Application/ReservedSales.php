<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application;

use Override;
use Phil\CommerceBundle\Application\Contract\SellableStock;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Repository\ProductRepository;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;

/**
 * The reserved sales, checked when the core reviews a cart and before it places it: a line of a product whose audience
 * does not admit the order's customer nor its customer group is no longer sold, and keeps an issue until it is removed.
 *
 * It answers through the core's `SellableStock`, the one review the core runs that sees the order, hence its buyer;
 * the product's stock is the logistics module's. A buyer who joined a group by an invitation link is admitted once the
 * application gives the order that group, with `OrderModifier::changeAudience()`, which also prices the cart for it.
 */
final readonly class ReservedSales implements SellableStock
{
    public function __construct(
        private ProductRepository $products,
        private ProductAccess $access,
    ) {
    }

    #[Override]
    public function covers(SellableReference $reference, int $quantity, Order $order): bool
    {
        $sku = ProductSellables::TYPE === $reference->type ? $reference->id : PriceRuleSellables::skuOf($reference);
        $product = null === $sku ? null : $this->products->find($sku);
        $group = $order->customerGroup();

        return !$product instanceof Product || $this->access->admits($product, Shopper::of($order->customer(), null === $group ? [] : [$group]));
    }
}
