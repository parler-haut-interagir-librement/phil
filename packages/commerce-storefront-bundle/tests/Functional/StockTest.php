<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\OrderLifecycle;
use Phil\CommerceBundle\Application\OrderWorkflow;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceLogisticsBundle\Application\Stock;
use Phil\CommerceLogisticsBundle\Domain\Model\Location;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Infrastructure\Logistics\LogisticsOrderStock;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestDelivery;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * A store with the storefront and the logistics module, and nothing configured to join them.
 */
#[CoversClass(CheckoutFlow::class)]
#[CoversClass(LogisticsOrderStock::class)]
final class StockTest extends StorefrontTestCase
{
    /** @var list<string> the numbers of the orders already looked at, as they are random */
    private array $seen = [];

    #[Override]
    protected static function kernelOptions(): array
    {
        return ['environment' => TestKernel::STOCKED];
    }

    protected function setUp(): void
    {
        parent::setUp();
        TestDelivery::$enabled = false;
        $this->entityManager()->persist(Location::of('shop', 'Shop'));
        $this->entityManager()->flush();
    }

    public function testAPlacedOrderHoldsItsUnits(): void
    {
        $this->receive('MAP', 3);

        self::assertSame(OrderState::Placed, $this->buy('MAP', 2)->state());
        self::assertSame(1, $this->available('MAP'));
    }

    public function testACancelledOrAnExpiredOrderGivesItsUnitsBack(): void
    {
        $this->receive('MAP', 3);

        foreach ([OrderWorkflow::CANCEL, OrderWorkflow::EXPIRE] as $end) {
            $order = $this->buy('MAP', 2);
            self::assertSame(1, $this->available('MAP'));
            $this->service(OrderLifecycle::class)->apply($order, $end, new DateTimeImmutable());
            $this->entityManager()->flush();
            self::assertSame(3, $this->available('MAP'));
        }
    }

    public function testUnitsSoldSinceTheReviewAreRefusedOnTheReviewPage(): void
    {
        $this->receive('MAP', 2);
        $this->addToCart('MAP', 2);
        $this->giveDetails();
        $review = $this->client->request('GET', '/shop/checkout/review');

        $this->service(Stock::class)->adjust('MAP', 'shop', -1, new DateTimeImmutable());
        $this->entityManager()->flush();
        $this->client->request('POST', '/shop/checkout/place', $this->placement($review, 'offline'));

        self::assertResponseRedirects('/shop/checkout/review', 303);
        self::assertSame(OrderState::Cart, $this->lastOrder()->state());
        self::assertSame(1, $this->available('MAP'));
    }

    public function testAPreorderedProductAndAnUntrackedOneAreStillSold(): void
    {
        $this->receive('DICE', 1);
        $this->service(Stock::class)->allowBackorders('DICE');
        $this->entityManager()->flush();

        self::assertSame(OrderState::Placed, $this->buy('DICE', 3)->state());
        self::assertSame(2, $this->service(Stock::class)->backordered('DICE'));
        self::assertSame(OrderState::Placed, $this->buy('MAP', 2)->state());
    }

    private function receive(string $sku, int $quantity): void
    {
        $this->service(Stock::class)->receive($sku, 'shop', $quantity, new DateTimeImmutable());
        $this->entityManager()->flush();
    }

    private function buy(string $sku, int $quantity): Order
    {
        $this->client->getCookieJar()->clear();
        $this->addToCart($sku, $quantity);
        $this->giveDetails();
        $this->client->request('POST', '/shop/checkout/place', $this->placement($this->client->request('GET', '/shop/checkout/review'), 'offline'));
        self::assertResponseRedirects();

        return $this->lastOrder();
    }

    private function available(string $sku): int
    {
        $this->entityManager()->clear();

        return $this->service(Stock::class)->available($sku);
    }

    private function lastOrder(): Order
    {
        foreach ($this->entityManager()->getRepository(Order::class)->findAll() as $order) {
            if (!\in_array($order->number, $this->seen, true)) {
                $this->seen[] = $order->number;

                return $order;
            }
        }

        self::fail('No new order.');
    }
}
