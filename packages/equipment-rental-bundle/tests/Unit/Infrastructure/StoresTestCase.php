<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit\Infrastructure;

use DateInterval;
use LogicException;
use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Application\HolderErasure;
use Phil\EquipmentRentalBundle\Event\PhotosForgotten;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;
use Phil\Stockroom\Place;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What the tables keep, on SQLite and on each server.
 */
abstract class StoresTestCase extends TestCase
{
    abstract protected function world(): RentalWorld;

    public function testAnEquipmentAKitAndTheAccessoriesComeBackAsTheyWereSaved(): void
    {
        $world = $this->world();
        $camera = $world->equipments->get('camera');
        self::assertInstanceOf(Equipment::class, $camera);
        self::assertSame(2000, $camera->deposit?->minorUnits);
        self::assertSame(500, $camera->lateFee?->amount->minorUnits);
        self::assertEquals($camera, $world->equipments->ofItem($world->cameras));
        self::assertNull($world->equipments->get('camera '), 'a trailing space is another identifier');
        self::assertNull($world->equipments->ofItem('other'));

        $world->catalog->saveKit(new Kit('duo', 'Duo', [new RentalLine('camera', 2)]));
        self::assertSame(2, $world->kits->get('duo')?->parts->lines[0]->quantity);
        self::assertNull($world->kits->get('other'));

        $world->catalog->attach('studio', [new Accessory('camera', 1, false)]);
        self::assertEquals([new Accessory('camera', 1, false)], $world->accessories->of('studio'));
        self::assertSame([], $world->accessories->of('other'));

        self::assertSame(['camera' => 'Camera'], $world->directory->names(['camera', 'camera', 'other']));
        self::assertEquals([$camera], $world->directory->equipments(10));
        self::assertCount(1, $world->directory->kits(10));
        self::assertSame([], $world->directory->kits(10, 1));
    }

    public function testAnItemIsOfferedByOneEquipment(): void
    {
        $world = $this->world();
        $this->expectException(InvalidRental::class);
        $world->equipments->save(new Equipment('other', 'Other', [$world->cameras]));
    }

    public function testTheLastPieceLeavesOnce(): void
    {
        $world = $this->world();
        $span = $world->span('2027-01-05 09:00', '2027-01-05 17:00');
        $world->desk->book(Selection::of('camera', 3), $span, 'card-1');

        try {
            $world->desk->book(Selection::of('camera', 2), $span, 'card-2');
            self::fail('One camera is left.');
        } catch (RentalRefused $rentalRefused) {
            self::assertSame(['free' => 1], $rentalRefused->decision->refusals[0]->violation->parameters);
        }

        $world->desk->book(Selection::of('camera'), $span, 'card-2');
        self::assertCount(2, $world->rentals->occupying('camera', $span));
        self::assertSame([], $world->rentals->occupying('camera', $world->span('2027-01-06 09:00', '2027-01-06 17:00')));
        self::assertCount(2, $world->rentals->starting($world->span('2027-01-05 00:00', '2027-01-06 00:00'), 10));
        self::assertCount(1, $world->rentals->starting($world->span('2027-01-05 00:00', '2027-01-06 00:00'), 1));
    }

    public function testARentalLivesFromItsHandoverToItsSettlement(): void
    {
        $world = $this->world();
        $rental = $world->desk->book(Selection::of('camera', 2), $world->span('2027-01-04 09:00', '2027-01-05 09:00'), 'card-1', 'order-1');
        self::assertEquals($rental, $world->rentals->get($rental->id));
        self::assertEquals([$rental], $world->rentals->ofReference('order-1'));

        $world->deposits->record($rental->id, 'envelope 12');
        $world->counter->handOver($rental->id, [new PickedPiece($world->cameras, 2, new Evidence('scratched', ['photo-1']))]);

        $out = $world->rentals->get($rental->id);
        self::assertSame(RentalStatus::Out, $out?->status);
        self::assertSame('scratched', $out->handed[0]->evidence->note);
        self::assertCount(1, $world->rentals->occupying('camera', $world->span('2028-01-01 09:00', '2028-01-02 09:00')), 'pieces out may be out for long');

        $world->clock->modify('2027-01-06 09:00:00');
        self::assertEquals([$out], $world->rentals->overdue($world->clock->now(), 10));
        $world->counter->takeBack($rental->id, [new CountedPiece($world->cameras, 1, PieceCondition::Good), new CountedPiece($world->cameras, 1, PieceCondition::Damaged, new Evidence('broken'))]);
        self::assertSame([], $world->rentals->overdue($world->clock->now(), 10));
        self::assertCount(1, $world->directory->toSettle(10));

        $world->deposits->settle($rental->id);
        $settled = $world->rentals->get($rental->id);
        self::assertTrue($settled?->isSettled());
        self::assertSame(1000, $settled->settlement?->charged->minorUnits);
        self::assertSame([], $world->directory->toSettle(10));
        self::assertEquals([$settled], $world->directory->ofHolder('card-1', 10));
        self::assertEquals([$settled], $world->directory->withStatus(RentalStatus::Returned, 10));

        $world->clock->modify('+1 year');
        self::assertCount(1, $world->desk->forget($world->clock->now()->sub(new DateInterval('PT720H'))));
        self::assertNull($world->rentals->get($rental->id));
    }

    public function testIdentifiersAreToldApartByTheByte(): void
    {
        $world = $this->world();
        $world->add('7', 2);
        $world->add('Lamp', 1);
        $world->add('lamp', 5);

        $span = $world->span('2027-01-04 09:00', '2027-01-05 17:00');
        $ann = $world->desk->book(Selection::of('7'), $span, 'ann', '1042');
        $world->desk->book(Selection::of('7'), $span, 'Ann', '1042');

        self::assertSame([1, 5], [$world->availability->free('Lamp', $span), $world->availability->free('lamp', $span)]);
        self::assertEquals([$ann], $world->directory->ofHolder('ann', 10));
        self::assertSame([], $world->directory->ofHolder('ann ', 10));
        self::assertCount(2, $world->rentals->ofReference('1042'));
        self::assertSame([], $world->rentals->ofReference('1042 '));
        self::assertNull($world->rentals->get($ann->id.' '));
        self::assertSame(['7' => '7', 'Lamp' => 'Lamp', 'lamp' => 'lamp'], $world->directory->names(['7', 'Lamp', 'lamp']));

        $out = $world->counter->handOver($ann->id);
        self::assertEquals([new HandedPiece('7', '7', 1)], $out->handed);
        self::assertEquals($out, $world->rentals->get($ann->id));
        $world->erasure->erase('ann');
        self::assertCount(1, $world->directory->ofHolder('Ann', 10));
    }

    public function testPiecesBackLateAreInTheirTurnaround(): void
    {
        $world = $this->world();
        $world->add('microphone', 4, 15);

        $first = $world->counter->handOver($world->desk->book(Selection::of('microphone', 2), $world->span('2027-01-04 09:00', '2027-01-04 09:10'), 'card-1')->id);
        $next = $world->desk->book(Selection::of('microphone', 4), $world->span('2027-01-04 09:25', '2027-01-04 12:00'), 'card-2');
        $world->clock->sleep(25 * 60);
        $back = $world->counter->takeBack($first->id, [new CountedPiece('microphone', 2)]);
        self::assertEquals($back, $world->rentals->get($first->id));

        $pending = $world->counter->turnaroundPending($next->id);
        self::assertSame('09:40', $pending[0]->readyAt?->format('H:i'));
        self::assertSame(RentalStatus::Out, $world->counter->handOver($next->id, turnaroundAccepted: true)->status);
    }

    public function testMoreItemsThanTheStockroomLocksAtOnceAreLocked(): void
    {
        $world = $this->world();

        foreach (['a', 'b'] as $equipment) {
            $items = array_map(static fn (int $item): string => $equipment.$item, range(0, 299));
            $world->connection->transactional(static function () use ($world, $items): void {
                foreach ($items as $item) {
                    $world->stockroom->addItem($item, 'Piece', home: 'shelf', id: $item);
                }

                $world->stockroom->receive($items[299], 'shelf');
            });
            $world->catalog->save(new Equipment($equipment, 'Equipment', $items));
        }

        $rental = $world->desk->book(new Selection([new RentalLine('a'), new RentalLine('b')]), $world->span('2027-01-04 09:00', '2027-01-04 12:00'), 'card-1');
        self::assertCount(2, $world->counter->handOver($rental->id)->handed);
    }

    public function testAHoldPastItsTimeExpires(): void
    {
        $world = $this->world();
        $held = $world->desk->hold(Selection::of('camera'), $world->span('2027-01-05 09:00', '2027-01-05 17:00'), 'card-1');
        self::assertSame(0, $world->desk->expireHolds());
        $world->clock->sleep(1801);
        self::assertSame(1, $world->desk->expireHolds());
        self::assertSame(RentalStatus::Expired, $world->rentals->get($held->id)?->status);
    }

    public function testNothingIsKeptWhenTheWorkFails(): void
    {
        $world = $this->world();
        $rental = $world->desk->book(Selection::of('camera'), $world->span('2027-01-05 09:00', '2027-01-05 17:00'), 'card-1');

        try {
            $world->rentals->exclusively(['camera'], static function () use ($world, $rental): never {
                $world->rentals->remove($rental->id);
                $world->stockroom->issue($world->cameras, Place::holder($rental->id), 2);

                throw new RuntimeException('The work failed.');
            });
        } catch (RuntimeException) {
        }

        self::assertInstanceOf(Rental::class, $world->rentals->get($rental->id));
        self::assertSame(4, $world->stockroom->available($world->cameras));
        self::assertSame([], $world->stockroom->movementsOf($rental->id));
    }

    public function testAPersonIsForgottenOnceTheirRentalsAreSettled(): void
    {
        $world = $this->world();
        $rental = $world->desk->book(Selection::of('camera'), $world->span('2027-01-04 09:00', '2027-01-05 09:00'), 'card-1', 'order-1');
        $other = $world->desk->book(Selection::of('camera'), $world->span('2027-01-04 09:00', '2027-01-05 09:00'), 'card-2');
        $world->deposits->record($rental->id, 'envelope 12');
        $world->counter->handOver($rental->id, [new PickedPiece($world->cameras, 1, new Evidence('scratched', ['photo-1']))]);

        $erased = $world->erasure->erase('card-1');
        self::assertSame([0, 1], [$erased->erased, $erased->waiting]);
        self::assertSame('card-1', $world->rentals->get($rental->id)?->holder);

        $world->counter->takeBack($rental->id, [new CountedPiece($world->cameras, 1, PieceCondition::Good)]);
        $world->deposits->settle($rental->id);
        self::assertSame(1, $world->erasure->eraseWaiting());

        $forgotten = $world->rentals->get($rental->id);
        self::assertSame(HolderErasure::ERASED, $forgotten->holder);
        self::assertNull($forgotten->reference);
        self::assertNull($forgotten->depositReference);
        self::assertEquals(new Evidence(), $forgotten->handed[0]->evidence);
        self::assertSame(['photo-1'], $world->events->of(PhotosForgotten::class)[0]->photos);
        self::assertSame('card-2', $world->rentals->get($other->id)?->holder);
        self::assertSame(0, $world->erasure->eraseWaiting());
    }

    public function testAnOldViewOfTheStockIsRefusedOnAServer(): void
    {
        $world = $this->world();
        $isServer = $this->readsAnOldView();
        $world->connection->beginTransaction();

        if ($isServer) {
            $this->expectException(LogicException::class);
        }

        try {
            self::assertSame(1, $world->rentals->exclusively(['camera'], static fn (): int => 1));
        } finally {
            $world->connection->rollBack();
        }
    }

    /**
     * Whether a transaction of the connection keeps reading what it read first.
     */
    protected function readsAnOldView(): bool
    {
        return false;
    }
}
