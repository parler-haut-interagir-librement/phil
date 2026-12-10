<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Fixture;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\Money\Currency;
use Phil\Money\Money;

final class InMemoryOrders implements OrderRepository
{
    /** @var array<string, Order> */
    private array $orders = [];

    #[Override]
    public function find(string $number): ?Order
    {
        return $this->orders[$number] ?? null;
    }

    #[Override]
    public function add(Order $order): void
    {
        $this->orders[$order->number] = $order;
    }

    public function forget(string $number): void
    {
        unset($this->orders[$number]);
    }

    /**
     * A cart of one line of dice, kept here.
     */
    public function cart(string $number): Order
    {
        $order = Order::open($number, Currency::of('CAD'));
        $price = Money::of(1_000, Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'dice'), 'Dice', $price, 'goods'), 1, $price);
        $this->add($order);

        return $order;
    }
}
