<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceStorefrontBundle\Application\Contract\UnitOfWork;
use Phil\CommerceStorefrontBundle\Domain\Repository\CartRepository;
use Psr\Clock\ClockInterface;

/**
 * Lets idle carts go: a cart nobody touched for the configured time, and never taken to checkout, loses its token —
 * the cookie then names nothing — and its order, still a cart, is cancelled. Such a cart holds no personal data: only
 * products and a token's hash.
 */
final readonly class CartSweeper
{
    public function __construct(
        private CartRepository $carts,
        private OrderRepository $orders,
        private UnitOfWork $work,
        private ClockInterface $clock,
        private int $idleDays = 30,
    ) {
    }

    /**
     * @param positive-int $limit
     *
     * @return int the carts let go
     */
    public function sweep(int $limit = 500): int
    {
        $now = $this->clock->now();
        $idle = $this->carts->idleSince($now->modify(\sprintf('-%d days', $this->idleDays)), $limit);

        foreach ($idle as $cart) {
            $order = $this->orders->find($cart->orderNumber);

            if ($order instanceof Order && OrderState::Cart === $order->state()) {
                $order->cancel($now);
            }

            $this->carts->remove($cart);
        }

        $this->work->commit();

        return \count($idle);
    }
}
