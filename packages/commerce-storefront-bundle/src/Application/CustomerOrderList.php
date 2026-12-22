<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerOrders;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;

/**
 * A customer's orders for their account, and who may see one: the customer the order was placed for, or the one who
 * claimed a guest's order afterwards.
 */
final readonly class CustomerOrderList
{
    public const int PAGE = 20;

    public function __construct(
        private CustomerOrders $customerOrders,
        private OrderRepository $orders,
        private CheckoutRepository $checkouts,
    ) {
    }

    /**
     * @return array{list<Order>, string|null} the orders of the page, and the cursor of the next one
     */
    public function page(string $customer, ?string $after = null): array
    {
        if ('' === $customer) {
            return [[], null];
        }

        $orders = $this->customerOrders->ordersOf($customer, $after, self::PAGE + 1);

        return [\array_slice($orders, 0, self::PAGE), \count($orders) > self::PAGE ? $orders[self::PAGE - 1]->number : null];
    }

    public function owns(string $customer, Order $order): bool
    {
        if ('' === $customer) {
            return false;
        }

        if ($order->customer() === $customer) {
            return true;
        }

        $checkout = $this->checkouts->find($order->number);

        return $checkout instanceof Checkout && $checkout->claimedBy() === $customer;
    }

    public function find(string $number): ?Order
    {
        return $this->orders->find($number);
    }

    public function checkoutOf(Order $order): ?Checkout
    {
        return $this->checkouts->find($order->number);
    }
}
