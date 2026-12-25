<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Event\OrderCancelled;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\LineConfiguration;
use Phil\CommerceBundle\Domain\ValueObject\OptionDefinition;
use Phil\CommerceBundle\Domain\ValueObject\OptionSet;
use Phil\CommerceBundle\Domain\ValueObject\OptionValue;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceBundle\Domain\ValueObject\TextConstraints;
use Phil\CommerceLogisticsBundle\Application\CancelledOrderStock;
use Phil\CommerceLogisticsBundle\Application\Contract\StockLocks;
use Phil\CommerceLogisticsBundle\Application\OrderReservations;
use Phil\CommerceLogisticsBundle\Application\Stock;
use Phil\CommerceLogisticsBundle\Domain\Model\Location;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\InMemoryLogistics;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CancelledOrderStock::class)]
#[CoversClass(OrderReservations::class)]
final class OrderReservationsTest extends TestCase implements StockLocks
{
    /** @var list<list<string>> */
    private array $locked = [];

    private Stock $stock;

    private InMemoryLogistics $repository;

    private DateTimeImmutable $at;

    #[Override]
    protected function setUp(): void
    {
        $this->at = new DateTimeImmutable('2026-12-25 10:00:00 UTC');
        $this->repository = new InMemoryLogistics();
        $this->repository->addLocation(Location::of('shop', 'Shop'));

        $this->stock = new Stock($this->repository, $this->repository);
        $this->stock->receive('DICE', 'shop', 5, $this->at);
    }

    #[Override]
    public function lock(array $skus): void
    {
        $this->locked[] = $skus;
    }

    public function testOnlyTheProductsOfTheOrderAreLockedEachOnce(): void
    {
        $order = $this->order(['ticket', 'EVENING'], ['product', 'DICE']);
        $price = Money::of(1_000, Currency::of('CAD'));
        $shirt = Sellable::of(SellableReference::of('product', 'SHIRT'), 'Shirt', $price, 'goods', OptionSet::of(OptionDefinition::text('name', 'Name', TextConstraints::of(20))));

        foreach (['Ada', 'Grace'] as $name) {
            $order->add($shirt, 1, $price, LineConfiguration::of(['name' => OptionValue::chosen($name)]));
        }

        $order->add(Sellable::of(SellableReference::of('product', 'BOOK'), 'Book', $price, 'goods'), 1, $price);
        self::assertCount(5, $order->lines());
        new OrderReservations($this->stock, $this)->lock($order);

        self::assertSame([['DICE', 'SHIRT', 'BOOK']], $this->locked);
    }

    public function testAnOrderWithoutAProductLocksNothing(): void
    {
        new OrderReservations($this->stock, $this)->lock($this->order(['ticket', 'EVENING']));

        self::assertSame([], $this->locked);
    }

    public function testTheUnitsReservedComeBackOnceTheOrderIsCancelled(): void
    {
        $order = $this->order(['product', 'DICE']);
        $order->place($this->at);
        new OrderReservations($this->stock, $this)->reserve($order, $this->at);
        self::assertSame(3, $this->stock->available('DICE'));

        $cancelledAt = $this->at->modify('+1 day');
        $listener = new CancelledOrderStock($this->stock);
        $listener(new OrderCancelled('2026-0002', OrderState::Placed, null, null, false, null, $cancelledAt));
        self::assertSame(3, $this->stock->available('DICE'));

        // An application that already released the stock itself, or a listener run twice, gives nothing back twice.
        $listener(new OrderCancelled('2026-0001', OrderState::Placed, null, null, true, null, $cancelledAt));
        $listener(new OrderCancelled('2026-0001', OrderState::Placed, null, null, true, null, $cancelledAt));
        self::assertSame(5, $this->stock->available('DICE'));
        self::assertCount(3, $this->repository->movements);
        self::assertSame($cancelledAt, $this->repository->movements[2]->movedAt);
    }

    /**
     * @param array{string, string} ...$lines the type and the identifier of what each line sells, two units of it
     */
    private function order(array ...$lines): Order
    {
        $order = Order::open('2026-0001', Currency::of('CAD'));
        $price = Money::of(1_000, Currency::of('CAD'));

        foreach ($lines as [$type, $id]) {
            $order->add(Sellable::of(SellableReference::of($type, $id), $id, $price, 'goods'), 2, $price);
        }

        return $order;
    }
}
