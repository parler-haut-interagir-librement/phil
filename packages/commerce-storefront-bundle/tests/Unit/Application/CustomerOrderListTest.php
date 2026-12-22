<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use Override;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceStorefrontBundle\Application\Contract\CustomerOrders;
use Phil\CommerceStorefrontBundle\Application\CustomerOrderList;
use Phil\CommerceStorefrontBundle\Domain\Repository\CheckoutRepository;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomerOrderList::class)]
final class CustomerOrderListTest extends TestCase
{
    public function testAPageHoldsTwentyOrdersAndNamesTheLastWhenMoreFollow(): void
    {
        [$orders, $next] = $this->orders(21)->page('ada', 'A-0');

        self::assertCount(20, $orders);
        self::assertSame('A-1', $orders[0]->number);
        self::assertSame('A-20', $next);

        [$orders, $next] = $this->orders(20)->page('ada');
        self::assertCount(20, $orders);
        self::assertNull($next);
    }

    public function testNobodyHasNoOrder(): void
    {
        self::assertSame([[], null], $this->orders(3)->page(''));
    }

    private function orders(int $stored): CustomerOrderList
    {
        $customerOrders = new readonly class($stored) implements CustomerOrders {
            public function __construct(private int $stored)
            {
            }

            #[Override]
            public function ordersOf(string $customer, ?string $after, int $limit): array
            {
                TestCase::assertSame(CustomerOrderList::PAGE + 1, $limit);

                return array_map(static fn (int $number): Order => Order::open('A-'.$number, Currency::of('CAD')), range(1, $this->stored));
            }
        };

        return new CustomerOrderList($customerOrders, self::createStub(OrderRepository::class), self::createStub(CheckoutRepository::class));
    }
}
