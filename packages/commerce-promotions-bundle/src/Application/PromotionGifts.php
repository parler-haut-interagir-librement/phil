<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Application;

use Phil\CommerceBundle\Application\Contract\SellableStock;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommercePromotionsBundle\Domain\ValueObject\GiftOffer;
use Psr\Clock\ClockInterface;

/**
 * The gift lines the buy X, get Y promotions of a cart still give, each capped by the stock: the application adds them
 * through `OrderModifier`, at their unit price, and the promotion discounts them once in the cart. A promotion with
 * several products on its second list offers each, for the buyer to choose; the stock caps each apart.
 */
final readonly class PromotionGifts
{
    /**
     * @param iterable<SellableStock> $stocks the stocks the core reviews a cart with: a gift needs every one to cover it
     */
    public function __construct(
        private PromotionEvaluator $evaluator,
        private iterable $stocks,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return list<GiftOffer>
     */
    public function offers(Order $order): array
    {
        $offers = [];

        foreach ($this->evaluator->owedGifts($order, $this->clock->now()) as $owed) {
            foreach ($owed['skus'] as $sku) {
                $offers[] = new GiftOffer($owed['promotion']->code, $sku, $owed['quantity'], $this->available($order, $sku, $owed['quantity']));
            }
        }

        return $offers;
    }

    /**
     * The most units, up to those owed, the stocks cover on top of what the order already holds of the product.
     */
    private function available(Order $order, string $sku, int $owed): int
    {
        $reference = SellableReference::of(ProductSellables::TYPE, $sku);
        $held = 0;

        foreach ($order->lines() as $line) {
            $held += ProductSellables::TYPE === $line->reference->type && $line->reference->id === $sku ? $line->quantity : 0;
        }

        // The stock that covers some units covers fewer: the largest number covered is found by halving.
        $low = 0;
        $high = $owed;

        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);

            if ($this->covers($reference, $held + $middle, $order)) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }

        return $low;
    }

    private function covers(SellableReference $reference, int $quantity, Order $order): bool
    {
        foreach ($this->stocks as $stock) {
            if (!$stock->covers($reference, $quantity, $order)) {
                return false;
            }
        }

        return true;
    }
}
