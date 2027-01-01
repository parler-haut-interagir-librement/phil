<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Event\PiecesReturned;
use Phil\EquipmentRental\Event\RentalHandedOver;
use Phil\EquipmentRental\Evidence;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalLock;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\ReturnedPiece;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Stockroom\Exception\UnknownStock;
use Phil\Stockroom\Holding;
use Phil\Stockroom\ItemCondition;
use Phil\Stockroom\MovementKind;
use Phil\Stockroom\Place;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RentalLock::class)]
#[CoversClass(EquipmentCatalog::class)]
#[CoversClass(CountedPiece::class)]
#[CoversClass(PickedPiece::class)]
#[CoversClass(Equipment::class)]
#[CoversClass(Rental::class)]
#[CoversClass(RentalAvailability::class)]
#[CoversClass(PiecesReturned::class)]
#[CoversClass(RentalCounter::class)]
#[CoversClass(RentalHandedOver::class)]
final class RentalCounterTest extends TestCase
{
    public function testAPreparationNamesTheContainersHomeFirst(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->pieces('lamps', 2);
        $shop->stockroom->addContainer('Attic', id: 'attic');
        $shop->stockroom->receive('chairs', 'attic', 3);
        $shop->catalog->setAside('chairs', 1);

        $rental = $shop->desk->book(new Selection([new RentalLine('chairs', 5), new RentalLine('lamps', 2)]), Counter::march('12:00', '14:00'), 'account-7');
        $shop->stockroom->lose('lamps', Place::container('shelf'));

        [$chairs, $lamps] = $shop->counter->preparation($rental->id);
        self::assertSame(['chairs', 'Equipment chairs', 5, 6], [$chairs->equipment, $chairs->name, $chairs->quantity, $chairs->available]);
        self::assertEquals([new Holding('chairs', Place::container('shelf'), 4), new Holding('chairs', Place::container('attic'), 3)], $chairs->sources);
        self::assertFalse($chairs->isShort());
        self::assertSame(1, $lamps->available);
        self::assertTrue($lamps->isShort());
    }

    public function testAPreparationLeavesOutWhatDoesNotLeave(): void
    {
        $shop = new Counter();
        $shop->units('projectors', ['p-1', 'p-2']);

        $rental = $shop->desk->book(Selection::of('projectors', 2), Counter::march('12:00', '14:00'), 'account-7');
        $shop->stockroom->setCondition('p-1', ItemCondition::NeedsRepair);

        $line = $shop->counter->preparation($rental->id)[0];
        self::assertEquals([new Holding('p-2', Place::container('shelf'), 1)], $line->sources);
        self::assertSame(1, $line->available);
    }

    public function testTheRentalsToPrepareAndThoseOverdueAreListed(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 9);

        $late = $shop->desk->book(Selection::of('chairs'), Counter::march('14:00', '15:00'), 'account-7');
        $early = $shop->desk->book(Selection::of('chairs'), Counter::march('12:00', '13:00'), 'account-7');
        $shop->desk->book(Selection::of('chairs'), Counter::march('16:00', '17:00'), 'account-7');
        $ids = static fn (Rental $rental): string => $rental->id;

        self::assertSame([$early->id, $late->id], array_map($ids, $shop->counter->toPrepare(Counter::march('12:00', '16:00'))));
        self::assertSame([$early->id], array_map($ids, $shop->counter->toPrepare(Counter::march('12:00', '16:00'), 1)));

        $shop->counter->handOver($late->id);
        $shop->counter->handOver($early->id);
        $shop->clock->sleep(5 * 3_600);
        self::assertSame([$early->id], array_map($ids, $shop->counter->overdue()));
        $shop->clock->sleep(1);
        self::assertSame([$early->id, $late->id], array_map($ids, $shop->counter->overdue()));
        self::assertSame([$early->id], array_map($ids, $shop->counter->overdue(1)));
    }

    public function testThePiecesLeaveInTheOrderOfTheItems(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);
        $shop->stockroom->addItem('OLD', 'Old chair', home: 'shelf', id: 'old-chairs');
        $shop->stockroom->receive('old-chairs', 'shelf', 5);
        $shop->catalog->save(new Equipment('chairs', 'Chair', ['chairs', 'old-chairs']));

        $rental = $shop->desk->book(Selection::of('chairs', 4), Counter::march('10:00', '14:00'), 'account-7', 'order-42');
        $shop->events->flush();

        $out = $shop->counter->handOver($rental->id);
        self::assertSame(RentalStatus::Out, $out->status);
        self::assertEquals(Counter::at(Counter::NOW), $out->handedOverAt);
        self::assertEquals([new HandedPiece('chairs', 'chairs', 2), new HandedPiece('chairs', 'old-chairs', 2)], $out->handed);
        self::assertEquals($out, $shop->rental($rental->id));
        self::assertSame([0, 3], [$shop->stockroom->available('chairs'), $shop->stockroom->available('old-chairs')]);
        self::assertEquals([new Holding('chairs', Place::holder($rental->id), 2)], $shop->stockroom->holdings('chairs'));
        self::assertCount(2, $shop->stockroom->movementsOf($rental->id));
        self::assertEquals([new RentalHandedOver($rental->id, 'order-42')], $shop->events->flush());
    }

    public function testTheUnitScannedLeavesWithItsEvidence(): void
    {
        $shop = new Counter();
        $shop->units('7', ['1042', '1043']);

        $rental = $shop->desk->book(Selection::of('7'), Counter::march('10:00', '14:00'), 'account-7');
        $evidence = new Evidence('Scratch on the lid.', ['photo-118']);

        self::assertEquals([new HandedPiece('7', '1043', 1, $evidence)], $shop->counter->handOver($rental->id, [new PickedPiece('1043', evidence: $evidence)])->handed);
        self::assertSame([1, 0], [$shop->stockroom->available('1042'), $shop->stockroom->available('1043')]);
        self::assertSame('Scratch on the lid.', $shop->stockroom->movementsOf($rental->id)[0]->note);
    }

    /**
     * @return iterable<string, array{list<PickedPiece>, string}>
     */
    public static function badPicks(): iterable
    {
        yield 'too few' => [[new PickedPiece('p-1')], 'The rental takes 2 pieces of "projectors", not 1.'];
        yield 'too many' => [[new PickedPiece('p-1'), new PickedPiece('p-2'), new PickedPiece('p-3')], 'The rental takes 2 pieces of "projectors", not 3.'];
        yield 'of another equipment' => [[new PickedPiece('p-1'), new PickedPiece('p-2'), new PickedPiece('chairs')], 'A piece picked belongs to none of the equipments of the rental.'];
    }

    /**
     * @param list<PickedPiece> $picked
     */
    #[DataProvider('badPicks')]
    public function testThePiecesPickedAreThoseOfTheRental(array $picked, string $message): void
    {
        $shop = new Counter();
        $shop->units('projectors', ['p-1', 'p-2', 'p-3']);
        $shop->pieces('chairs', 4);

        $rental = $shop->desk->book(Selection::of('projectors', 2), Counter::march('10:00', '14:00'), 'account-7');
        $shop->events->flush();

        self::assertSame($message, Counter::invalid(static fn (): Rental => $shop->counter->handOver($rental->id, $picked)));
        self::assertSame([], $shop->stockroom->movementsOf($rental->id));
        self::assertSame(RentalStatus::Confirmed, $shop->rental($rental->id)->status);
        self::assertSame([], $shop->events->flush());
    }

    public function testOneUnitIsNotTwoPieces(): void
    {
        $shop = new Counter();
        $shop->units('projectors', ['p-1', 'p-2']);

        $rental = $shop->desk->book(Selection::of('projectors', 2), Counter::march('10:00', '14:00'), 'account-7');

        self::assertSame(['projectors full {"free":1}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($rental->id, [new PickedPiece('p-1'), new PickedPiece('p-1')])));
        self::assertSame([], $shop->stockroom->movementsOf($rental->id));
    }

    public function testPiecesSetAsideLeaveOnlyWhenChosenByHand(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->desk->book(Selection::of('chairs', 4), Counter::march('10:00', '14:00'), 'account-7');
        $shop->catalog->setAside('chairs', 1);

        self::assertSame(['chairs full {"free":3}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($rental->id)));
        self::assertSame(4, $shop->stockroom->available('chairs'));
        self::assertSame(RentalStatus::Out, $shop->counter->handOver($rental->id, [new PickedPiece('chairs', 4)])->status);
    }

    public function testNothingLeavesWhenOneEquipmentIsShort(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->pieces('tables', 1);

        $rental = $shop->desk->book(new Selection([new RentalLine('chairs'), new RentalLine('tables')]), Counter::march('10:00', '14:00'), 'account-7');
        $shop->stockroom->lose('tables', Place::container('shelf'));

        self::assertSame(['tables full {"free":0}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($rental->id)));
        self::assertSame(4, $shop->stockroom->available('chairs'));
    }

    public function testOnlyAConfirmedRentalLeavesBeforeItsEnd(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $held = $shop->desk->hold(Selection::of('chairs'), Counter::march('10:00', '10:20'), 'account-7');
        $handOver = static fn (): Rental => $shop->counter->handOver($held->id);

        self::assertSame('A rental held is not handed over.', Counter::invalid($handOver));
        $shop->desk->confirm($held->id);
        $shop->clock->sleep(1_200);
        self::assertSame('The span of the rental is over: move it before handing it over.', Counter::invalid($handOver));
    }

    public function testARentalLeavesOnceItsDepositIsHeld(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4, deposit: Counter::cad(500));

        $rental = $shop->desk->book(Selection::of('chairs'), Counter::march('10:00', '14:00'), 'account-7');

        self::assertSame('The deposit of the rental is not held yet.', Counter::invalid(static fn (): Rental => $shop->counter->handOver($rental->id)));
        $shop->deposits->hold($rental->id);
        self::assertSame(RentalStatus::Out, $shop->counter->handOver($rental->id)->status);
    }

    public function testARentalLeavesEarlyWhenItsPiecesAreFreeUntilItsStart(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4, preparation: 30);

        $rental = $shop->desk->book(Selection::of('chairs', 4), Counter::march('14:00', '16:00'), 'account-7');
        $other = $shop->desk->book(Selection::of('chairs', 3), Counter::march('12:00', '13:00'), 'account-8');

        self::assertSame(['chairs full {"free":1}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($rental->id)));
        $shop->desk->cancel($other->id);
        self::assertSame(RentalStatus::Out, $shop->counter->handOver($rental->id)->status);
        self::assertSame(0, $shop->availability->free('chairs', Counter::march('12:00', '13:00')));
    }

    public function testDuringItsPreparationOnlyThePiecesThereAreChecked(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4, preparation: 30);

        $rental = $shop->desk->book(Selection::of('chairs', 4), Counter::march('10:30', '16:00'), 'account-7');
        // Written by hand, over the same chairs.
        $shop->rentals->save(Counter::written(Counter::march('10:00', '10:30')));

        self::assertSame(RentalStatus::Out, $shop->counter->handOver($rental->id)->status);
    }

    public function testPiecesComeBackInPartThenWhole(): void
    {
        $shop = new Counter();
        $shop->pieces('chair', 40);

        $rental = $shop->desk->book(Selection::of('chair', 40), Counter::march('10:00', '14:00'), 'account-7', 'order-42');
        $shop->counter->handOver($rental->id);
        $shop->events->flush();

        $evidence = new Evidence('Broken hinge.', ['photo-119']);

        $partly = $shop->counter->takeBack($rental->id, [new CountedPiece('chair', 38), new CountedPiece('chair', 1, PieceCondition::Damaged, $evidence)]);
        self::assertSame(RentalStatus::Out, $partly->status);
        self::assertEquals([new HandedPiece('chair', 'chair', 1)], $partly->outstanding());
        self::assertEquals(new ReturnedPiece('chair', 'chair', 1, PieceCondition::Damaged, Counter::at(Counter::NOW), $evidence), $partly->returned[1]);
        self::assertSame(39, $shop->stockroom->available('chair'));
        self::assertSame(1, $shop->catalog->equipment('chair')->setAside);
        self::assertEquals([new PiecesReturned($rental->id, false, 'order-42')], $shop->events->flush());

        $whole = $shop->counter->writeOff($rental->id, new Evidence('Never came back.'));
        self::assertSame(RentalStatus::Returned, $whole->status);
        self::assertSame(PieceCondition::Lost, $whole->returned[2]->condition);
        self::assertCount(1, $shop->stockroom->holdings('chair'));
        self::assertEquals([new PiecesReturned($rental->id, true, 'order-42')], $shop->events->flush());

        $notes = [];

        foreach ($shop->stockroom->movementsOf($rental->id) as $movement) {
            $notes[$movement->kind->value][] = $movement->note;
        }

        self::assertSame(['Never came back.'], $notes[MovementKind::Loss->value] ?? null);
        self::assertEqualsCanonicalizing([null, 'Broken hinge.'], $notes[MovementKind::Return->value] ?? null);
    }

    public function testTheSameCountSentTwiceIsRefused(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->desk->book(Selection::of('chairs', 3), Counter::march('12:00', '14:00'), 'account-7');
        $shop->counter->handOver($rental->id);
        $takeOne = static fn (int $seen): Rental => $shop->counter->takeBack($rental->id, [new CountedPiece('chairs')], seen: $seen);

        $takeOne(0);
        self::assertSame('Pieces came back in the meantime: count those still out again.', Counter::invalid(static fn (): Rental => $takeOne(0)));
        self::assertSame(1, $takeOne(1)->outstanding()[0]->quantity);
    }

    public function testADamagedUnitWaitsForItsRepair(): void
    {
        $shop = new Counter();
        $shop->units('7', ['1042', '1043']);

        $rental = $shop->out('7', 2, Counter::march('10:00', '14:00'));
        $shop->counter->takeBack($rental->id, [new CountedPiece('1042', condition: PieceCondition::Damaged), new CountedPiece('1043')]);

        self::assertSame(ItemCondition::NeedsRepair, $shop->stockroom->item('1042')?->condition);
        self::assertSame(ItemCondition::Usable, $shop->stockroom->item('1043')?->condition);
        self::assertSame(0, $shop->catalog->equipment('7')->setAside);
    }

    public function testAUnitRetiredWhileItWasOutStaysRetiredWhenItComesBackDamaged(): void
    {
        $shop = new Counter();
        $shop->units('projectors', ['p-1']);

        $rental = $shop->out('projectors', 1, Counter::march('10:00', '14:00'));
        $shop->stockroom->setCondition('p-1', ItemCondition::Retired);
        $shop->counter->takeBack($rental->id, [new CountedPiece('p-1', condition: PieceCondition::Damaged)]);

        self::assertSame(ItemCondition::Retired, $shop->stockroom->item('p-1')?->condition);
        self::assertEquals([new Holding('p-1', Place::container('shelf'), 1)], $shop->stockroom->holdings('p-1'));
    }

    public function testNothingComesBackWhenTheCountIsWrong(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->pieces('tables', 4);

        $rental = $shop->out('chairs', 3, Counter::march('10:00', '14:00'));
        $more = 'More pieces are counted than the rental has out.';
        $message = static fn (CountedPiece ...$counted): string => Counter::invalid(static fn (): Rental => $shop->counter->takeBack($rental->id, array_values($counted)));

        self::assertSame($more, $message(new CountedPiece('chairs', 4)));
        self::assertSame($more, $message(new CountedPiece('chairs', 2), new CountedPiece('chairs', 2, PieceCondition::Damaged)));
        self::assertSame($more, $message(new CountedPiece('chairs'), new CountedPiece('tables')));
        self::assertSame('Count at least one piece.', $message());
        self::assertSame(1, $shop->stockroom->available('chairs'));
        self::assertSame(0, $shop->catalog->equipment('chairs')->setAside);
    }

    public function testOnlyARentalThatIsOutComesBack(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->out('chairs', 1, Counter::march('10:00', '14:00'));
        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs')]);

        self::assertSame('More pieces are counted than the rental has out.', Counter::invalid(static fn (): Rental => $shop->counter->takeBack($rental->id, [new CountedPiece('chairs')])));
        self::assertSame('Count at least one piece.', Counter::invalid(static fn (): Rental => $shop->counter->writeOff($rental->id)));
        self::assertSame(4, $shop->stockroom->available('chairs'));
    }

    public function testPiecesGoBackToTheContainerNamedOrToTheirHome(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->stockroom->addContainer('Van', id: 'van');

        $rental = $shop->out('chairs', 3, Counter::march('10:00', '14:00'));

        try {
            $shop->counter->takeBack($rental->id, [new CountedPiece('chairs')], 'nowhere');
            self::fail('Pieces went back to a container that does not exist.');
        } catch (UnknownStock) {
            self::assertSame(1, $shop->stockroom->available('chairs'));
        }

        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs')], 'van');
        $shop->stockroom->setHome('chairs', null);
        self::assertSame('The item "CODE-chairs" has no home: name the container it goes back to.', Counter::invalid(static fn (): Rental => $shop->counter->takeBack($rental->id, [new CountedPiece('chairs')])));
        // A lost piece needs no container.
        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs', condition: PieceCondition::Lost)]);
        $shop->stockroom->setHome('chairs', 'shelf');
        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs')]);

        self::assertEquals([new Holding('chairs', Place::container('shelf'), 2), new Holding('chairs', Place::container('van'), 1)], $shop->stockroom->holdings('chairs'));
    }

    public function testPiecesOfAnEquipmentWithdrawnStillComeBackUnlessDamaged(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->out('chairs', 2, Counter::march('10:00', '14:00'));
        $shop->equipments->reset();

        self::assertSame(RentalStatus::Out, $shop->counter->takeBack($rental->id, [new CountedPiece('chairs')])->status);

        try {
            $shop->counter->takeBack($rental->id, [new CountedPiece('chairs', condition: PieceCondition::Damaged)]);
            self::fail('Pieces were set aside from an equipment that does not exist.');
        } catch (UnknownRental) {
            self::assertSame(3, $shop->stockroom->available('chairs'));
        }
    }

    public function testAnUnknownRentalIsRefused(): void
    {
        $this->expectExceptionObject(UnknownRental::rental());
        new Counter()->counter->handOver('nothing');
    }

    public function testAnEquipmentUnknownToTheStoreIsRefused(): void
    {
        $shop = new Counter();
        $shop->rentals->save(Counter::written(Counter::march('10:00', '14:00'), lines: [new RentedLine('nothing', 1)]));

        $this->expectExceptionObject(UnknownRental::equipment());
        $shop->counter->preparation('rental-1');
    }
}
