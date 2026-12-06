<?php

declare(strict_types=1);

namespace Phil\CommerceLogisticsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceLogisticsBundle\Application\Shipments;
use Phil\CommerceLogisticsBundle\Application\Stock;
use Phil\CommerceLogisticsBundle\Domain\Delivery\FulfilmentState;
use Phil\CommerceLogisticsBundle\Domain\Delivery\LineProgress;
use Phil\CommerceLogisticsBundle\Domain\Exception\StockRefused;
use Phil\CommerceLogisticsBundle\Domain\Model\LineCancellation;
use Phil\CommerceLogisticsBundle\Domain\Model\Location;
use Phil\CommerceLogisticsBundle\Domain\Model\Reservation;
use Phil\CommerceLogisticsBundle\Domain\Model\StockLevel;
use Phil\CommerceLogisticsBundle\Domain\Model\StockMovement;
use Phil\CommerceLogisticsBundle\Domain\Stock\MovementKind;
use Phil\CommerceLogisticsBundle\Domain\Stock\ReservationState;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\InMemoryLogistics;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\SwitchableAuthorization;
use Phil\CommerceLogisticsBundle\Tests\Unit\Support\TypedLineShipping;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * VA02: a club orders ten games, receives six, and cancels the four still to come.
 */
#[CoversClass(Shipments::class)]
#[CoversClass(Stock::class)]
#[CoversClass(Reservation::class)]
#[CoversClass(LineCancellation::class)]
#[CoversClass(LineProgress::class)]
#[CoversClass(StockRefused::class)]
final class LineCancellationTest extends TestCase
{
    private InMemoryLogistics $repository;

    private Stock $stock;

    private Shipments $shipments;

    private DateTimeImmutable $at;

    protected function setUp(): void
    {
        $this->repository = new InMemoryLogistics();
        $this->repository->addLocation(Location::of('warehouse', 'Warehouse', 10));
        $this->repository->addLocation(Location::of('store', 'Store', 0));

        $this->stock = new Stock($this->repository, $this->repository);
        $this->shipments = new Shipments($this->stock, $this->repository, new SwitchableAuthorization(), cancellations: $this->repository);
        $this->at = new DateTimeImmutable('2026-12-06T10:00:00Z');
    }

    public function testTheRestOfALineIsCancelledAfterAFirstParcel(): void
    {
        $this->stock->receive('GAME', 'warehouse', 6, $this->at);
        $this->stock->receive('GAME', 'store', 4, $this->at);

        $order = $this->order(['GAME' => 10]);
        $this->stock->reserve($order, $this->at);
        $this->shipments->ship($order, $this->at, ['product:GAME' => 6]);

        $later = $this->at->modify('+1 day');
        $cancellation = $this->shipments->cancelLeft($order, 'product:GAME', $later);

        self::assertSame(['1', 'product:GAME', 4, $later], [$cancellation->orderNumber, $cancellation->line, $cancellation->quantity, $cancellation->cancelledAt]);
        self::assertSame([$cancellation], $this->repository->cancellationsOf('1'));
        self::assertSame([], $this->repository->cancellationsOf('2'));

        $progress = $this->shipments->progress($order)['product:GAME'];
        self::assertSame(['product:GAME', 10, 6, 4, 0], [$progress->line, $progress->ordered, $progress->shipped, $progress->cancelled, $progress->left]);
        self::assertSame(['product:GAME' => 0], $this->shipments->left($order));
        self::assertSame(FulfilmentState::Shipped, $this->shipments->state($order));

        // The four held at the store go back on sale; the six that left stay shipped.
        self::assertSame([4, 0, 4], [$this->repository->level('GAME', 'store')?->onHand(), $this->repository->level('GAME', 'store')?->reserved(), $this->stock->available('GAME')]);
        self::assertSame([ReservationState::Shipped, ReservationState::Released], [$this->repository->reservations[0]->state(), $this->repository->reservations[1]->state()]);
        self::assertSame([0, 4, 0], [$this->repository->reservations[1]->shipped(), $this->repository->reservations[1]->released(), $this->repository->reservations[1]->remaining()]);
        $movement = array_last($this->repository->movements);
        self::assertInstanceOf(StockMovement::class, $movement);
        self::assertSame([MovementKind::Released, 'store', 0, -4, '1', $later], [$movement->kind, $movement->location, $movement->onHandChange, $movement->reservedChange, $movement->reference, $movement->movedAt]);

        $this->expectException(StockRefused::class);
        $this->expectExceptionMessageIsOrContains('1 of product:GAME cannot ship: 0 are left to ship.');

        $this->shipments->ship($order, $later, ['product:GAME' => 1]);
    }

    /**
     * Released from the newest reservation first: the oldest, which a partial shipment takes from, keeps its units.
     */
    public function testPartOfTheRestIsCancelledFromTheNewestReservation(): void
    {
        $this->stock->receive('GAME', 'warehouse', 3, $this->at);
        $this->stock->receive('GAME', 'store', 5, $this->at);

        $order = $this->order(['GAME' => 8, 'MAP' => 1]);
        $this->stock->reserve($order, $this->at);

        $this->shipments->cancelLeft($order, 'product:GAME', $this->at, 6);

        self::assertSame([[2, 1, ReservationState::Held], [0, 5, ReservationState::Released]], array_map(static fn (Reservation $reservation): array => [$reservation->remaining(), $reservation->released(), $reservation->state()], $this->repository->reservations));
        self::assertSame([2, 0], [$this->repository->level('GAME', 'warehouse')?->reserved(), $this->repository->level('GAME', 'store')?->reserved()]);
        self::assertSame(['product:GAME' => 2, 'product:MAP' => 1], $this->shipments->left($order));
        self::assertSame(FulfilmentState::Unshipped, $this->shipments->state($order));
        self::assertSame([MovementKind::Released, MovementKind::Released], array_map(static fn (StockMovement $movement): MovementKind => $movement->kind, \array_slice($this->repository->movements, -2)));
        self::assertSame([-5, -1], array_map(static fn (StockMovement $movement): int => $movement->reservedChange, \array_slice($this->repository->movements, -2)));

        $this->shipments->ship($order, $this->at, ['product:GAME' => 2]);
        self::assertSame(FulfilmentState::Partial, $this->shipments->state($order));
        self::assertSame([0, 2, 1, ReservationState::Shipped], [$this->repository->reservations[0]->remaining(), $this->repository->reservations[0]->shipped(), $this->repository->reservations[0]->released(), $this->repository->reservations[0]->state()]);
    }

    /**
     * Once the units asked are given back, the older reservations keep theirs; a reservation of another SKU, newer,
     * does not stop the search.
     */
    public function testOnlyTheUnitsAskedAreGivenBack(): void
    {
        $this->stock->receive('GAME', 'warehouse', 3, $this->at);
        $this->stock->receive('GAME', 'store', 5, $this->at);
        $this->stock->receive('MAP', 'warehouse', 1, $this->at);

        $order = $this->order(['GAME' => 8, 'MAP' => 1]);
        $this->stock->reserve($order, $this->at);

        self::assertSame(['GAME', 'GAME', 'MAP'], array_map(static fn (Reservation $reservation): string => $reservation->sku, $this->repository->reservations));
        self::assertSame(2, $this->stock->releasePart('1', 'GAME', 2, $this->at));
        self::assertSame([[3, 0], [3, 2], [1, 0]], array_map(static fn (Reservation $reservation): array => [$reservation->remaining(), $reservation->released()], $this->repository->reservations));
    }

    public function testAnOrderWhoseEveryUnitIsCancelledNeedsNoShipment(): void
    {
        $this->stock->receive('GAME', 'warehouse', 2, $this->at);
        $order = $this->order(['GAME' => 2], ['gift' => 1]);
        $this->stock->reserve($order, $this->at);

        $this->shipments->cancelLeft($order, 'product:GAME', $this->at);
        self::assertSame(FulfilmentState::Unshipped, $this->shipments->state($order));

        // An offer holds no stock: its cancellation releases nothing.
        $movements = \count($this->repository->movements);
        $this->shipments->cancelLeft($order, 'offer:gift', $this->at);

        self::assertCount($movements, $this->repository->movements);
        self::assertSame(FulfilmentState::NotRequired, $this->shipments->state($order));
        self::assertSame([0, ReservationState::Released], [$this->repository->level('GAME', 'warehouse')?->reserved(), $this->repository->reservations[0]->state()]);
    }

    public function testABackorderedRestIsCancelled(): void
    {
        $stock = new Stock($this->repository, $this->repository, $this->repository);
        $this->shipments = new Shipments($stock, $this->repository, new SwitchableAuthorization(), cancellations: $this->repository);
        $this->stock = $stock;
        $this->stock->receive('SHIRT', 'warehouse', 1, $this->at);
        $this->stock->allowBackorders('SHIRT');

        $order = $this->order(['SHIRT' => 3]);
        $this->stock->reserve($order, $this->at);
        self::assertSame([[1, 2], 2], [array_map(static fn (Reservation $reservation): int => $reservation->remaining(), $this->repository->reservations), $this->repository->level('SHIRT', 'warehouse')?->backordered()]);

        $this->shipments->ship($order, $this->at, ['product:SHIRT' => 1]);
        $this->shipments->cancelLeft($order, 'product:SHIRT', $this->at);

        self::assertSame([0, 0, 0], [$this->stock->backordered('SHIRT'), $this->repository->level('SHIRT', 'warehouse')?->reserved(), $this->repository->level('SHIRT', 'warehouse')?->onHand()]);
        self::assertSame(FulfilmentState::Shipped, $this->shipments->state($order));
    }

    /**
     * A part release gives back what is held of its SKU, never more; a SKU the order holds none of gives back nothing.
     */
    public function testAPartReleaseGivesBackNoMoreThanIsHeld(): void
    {
        $this->stock->receive('GAME', 'warehouse', 2, $this->at);
        $order = $this->order(['GAME' => 2]);
        $this->stock->reserve($order, $this->at);

        self::assertSame(1, $this->stock->releasePart('1', 'GAME', 1, $this->at));
        self::assertSame([1, 1], [$this->repository->reservations[0]->remaining(), $this->repository->reservations[0]->released()]);
        self::assertSame(0, $this->stock->releasePart('1', 'MAP', 1, $this->at));
        self::assertSame(1, $this->stock->releasePart('1', 'GAME', 5, $this->at));
        self::assertSame(ReservationState::Released, $this->repository->reservations[0]->state());
    }

    public function testOnlyAPlacedOrdersShippingLineIsCancelled(): void
    {
        $order = $this->order(['GAME' => 2], [], ['atelier' => 1]);
        $shipments = new Shipments($this->stock, $this->repository, new SwitchableAuthorization(), lineShipping: new TypedLineShipping(['workshop']), cancellations: $this->repository);

        foreach ([
            ['product:MAP', null, 'The order 1 has no line product:MAP.'],
            ['workshop:atelier', null, 'The line workshop:atelier of the order 1 does not ship: nothing of it leaves in a parcel.'],
            ['product:GAME', 0, '0 of product:GAME cannot be cancelled: 2 are left to deliver.'],
            ['product:GAME', 3, '3 of product:GAME cannot be cancelled: 2 are left to deliver.'],
        ] as [$line, $quantity, $message]) {
            try {
                $shipments->cancelLeft($order, $line, $this->at, $quantity);
                self::fail(\sprintf('%s was cancelled.', $line));
            } catch (StockRefused $refused) {
                self::assertSame($message, $refused->getMessage());
            }
        }

        $shipments->cancelLeft($order, 'product:GAME', $this->at, 2);

        try {
            $shipments->cancelLeft($order, 'product:GAME', $this->at);
            self::fail('Nothing left was cancelled.');
        } catch (StockRefused $stockRefused) {
            self::assertSame('0 of product:GAME cannot be cancelled: 0 are left to deliver.', $stockRefused->getMessage());
        }

        self::assertCount(1, $this->repository->cancellations);

        $this->expectException(StockRefused::class);
        $this->expectExceptionMessageIsOrContains('The order 9 is not placed: nothing of it ships.');

        $shipments->cancelLeft(Order::open('9', Currency::of('CAD')), 'product:GAME', $this->at);
    }

    public function testNothingIsCancelledWithoutARepository(): void
    {
        $shipments = new Shipments($this->stock, $this->repository, new SwitchableAuthorization());
        $order = $this->order(['GAME' => 1]);
        $this->repository->addCancellation(LineCancellation::of('1', 'product:GAME', 1, $this->at));

        // Without the repository, the cancellations are not read either.
        self::assertSame(['product:GAME' => 1], $shipments->left($order));

        $this->expectException(StockRefused::class);
        $this->expectExceptionMessageIsOrContains('The rest of a line cannot be cancelled: no repository keeps the cancellations.');

        $shipments->cancelLeft(Order::open('9', Currency::of('CAD')), 'product:GAME', $this->at);
    }

    public function testACancellationIsOfOneUnitOrMore(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('A cancellation of product:GAME cancels one unit or more; 0 is refused.');

        LineCancellation::of('1', 'product:GAME', 0, $this->at);
    }

    public function testACancellationOfAnotherOrderOrLineCountsNothing(): void
    {
        $order = $this->order(['GAME' => 3]);
        $this->repository->addCancellation(LineCancellation::of('2', 'product:GAME', 1, $this->at));
        $this->repository->addCancellation(LineCancellation::of('1', 'product:MAP', 1, $this->at));
        $this->repository->addCancellation(LineCancellation::of('1', 'product:GAME', 1, $this->at));
        $this->repository->addCancellation(LineCancellation::of('1', 'product:GAME', 1, $this->at));

        self::assertSame(['product:GAME' => 1], $this->shipments->left($order));
    }

    public function testAPartReleaseOfAReservationIsChecked(): void
    {
        $level = StockLevel::of('GAME', Location::of('warehouse', 'Warehouse', 10));
        $level->receive(5);

        $reservation = Reservation::hold('1', $level, 3);

        foreach ([0, 4] as $quantity) {
            try {
                $reservation->releasePart($level, $quantity);
                self::fail('A bad part was released.');
            } catch (StockRefused $refused) {
                self::assertSame(StockRefused::quantity($quantity)->getMessage(), $refused->getMessage());
            }
        }

        $reservation->releasePart($level, 1);
        self::assertSame([ReservationState::Held, 2, 1, 2], [$reservation->state(), $reservation->remaining(), $reservation->released(), $level->reserved()]);

        $reservation->release($level);
        self::assertSame([ReservationState::Released, 0, 3, 0], [$reservation->state(), $reservation->remaining(), $reservation->released(), $level->reserved()]);

        $this->expectException(StockRefused::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The reservation %s is no longer held.', $reservation->id));

        $reservation->releasePart($level, 1);
    }

    public function testAPartReleaseBelowOneIsRefusedBeforeAnyLookup(): void
    {
        $this->expectException(StockRefused::class);
        $this->expectExceptionMessageIsOrContains('A movement moves at least one unit; 0 does not.');

        $this->stock->releasePart('1', 'GAME', 0, $this->at);
    }

    /**
     * @param array<string, int> $products  SKU → quantity
     * @param array<string, int> $offers    code → quantity
     * @param array<string, int> $workshops code → quantity
     */
    private function order(array $products, array $offers = [], array $workshops = []): Order
    {
        $cad = Money::of(1_000, Currency::of('CAD'));
        $order = Order::open('1', Currency::of('CAD'));

        foreach ([['product', $products], ['offer', $offers], ['workshop', $workshops]] as [$type, $lines]) {
            foreach ($lines as $id => $quantity) {
                $order->add(Sellable::of(SellableReference::of($type, $id), $id, $cad, 'goods'), $quantity, $cad);
            }
        }

        $order->place($this->at);

        return $order;
    }
}
