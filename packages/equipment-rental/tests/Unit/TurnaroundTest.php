<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalRefusal;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pieces that came back late and leave again before they are ready: the counter is warned, and decides.
 */
#[CoversClass(CountedPiece::class)]
#[CoversClass(PickedPiece::class)]
#[CoversClass(Rental::class)]
#[CoversClass(RentalAvailability::class)]
#[CoversClass(RentalCounter::class)]
#[CoversClass(RentalRefusal::class)]
final class TurnaroundTest extends TestCase
{
    public function testPiecesBackLateLeaveAgainOnceSomeoneAccepts(): void
    {
        $shop = new Counter();
        $shop->pieces('microphones', 4, turnaround: 15);

        $next = $this->afterALateReturn($shop, 2);

        self::assertSame(['microphones 2 10:35'], $this->pending($shop, $next));
        self::assertSame(['microphones full {"free":2}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($next->id)));
        self::assertSame(RentalStatus::Confirmed, $shop->rental($next->id)->status);
        self::assertSame(4, $shop->stockroom->available('microphones'));

        self::assertSame(RentalStatus::Out, $shop->counter->handOver($next->id, turnaroundAccepted: true)->status);
        self::assertSame(0, $shop->stockroom->available('microphones'));
    }

    public function testATurnaroundHoldsToTheSecond(): void
    {
        $shop = new Counter();
        $shop->pieces('microphones', 4, turnaround: 15);

        $next = $this->afterALateReturn($shop, 2);

        $shop->clock->sleep(15 * 60 - 1);
        self::assertSame(['microphones 2 10:35'], $this->pending($shop, $next));
        $shop->clock->sleep(1);
        self::assertSame([], $this->pending($shop, $next));
        self::assertSame(RentalStatus::Out, $shop->counter->handOver($next->id)->status);
    }

    public function testTheLastPieceBackSaysWhenAllAreReady(): void
    {
        $shop = new Counter();
        $shop->pieces('microphones', 4, turnaround: 15);

        $first = $shop->out('microphones', 3, Counter::march('10:00', '10:10'));
        $next = $shop->desk->book(Selection::of('microphones', 4), Counter::march('10:25', '12:00'), 'account-8');
        $shop->clock->sleep(20 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('microphones', 2)]);
        $shop->clock->sleep(5 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('microphones', 1)]);

        self::assertSame(['microphones 1 10:40'], $this->pending($shop, $next));
        $shop->clock->sleep(10 * 60);
        self::assertSame(['microphones 3 10:40'], $this->pending($shop, $next));
    }

    public function testThePiecesReadyLeaveFirst(): void
    {
        $shop = new Counter();
        $shop->units('7', ['1041', '1042', '1043'], turnaround: 60);

        $first = $shop->out('7', 2, Counter::march('10:00', '10:30'));
        $shop->clock->sleep(20 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('1041'), new CountedPiece('1042')]);

        $one = $shop->desk->book(Selection::of('7'), Counter::march('10:20', '12:00'), 'account-8');

        self::assertSame([], $this->pending($shop, $one));
        self::assertEquals([new HandedPiece('7', '1043', 1)], $shop->counter->handOver($one->id)->handed);
    }

    public function testAPieceChosenByHandIsWarnedOfOnItsOwn(): void
    {
        $shop = new Counter();
        $shop->units('7', ['1042', '1043'], turnaround: 60);

        $first = $shop->out('7', 1, Counter::march('10:00', '10:30'));
        $shop->clock->sleep(20 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('1042')]);

        $one = $shop->desk->book(Selection::of('7'), Counter::march('10:20', '12:00'), 'account-8');

        self::assertSame([], $this->pending($shop, $one, [new PickedPiece('1043')]));
        self::assertSame(['7 0 11:20'], $this->pending($shop, $one, [new PickedPiece('1042')]));
        self::assertSame(['7 full {"free":0}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($one->id, [new PickedPiece('1042')])));
        self::assertEquals([new HandedPiece('7', '1042', 1)], $shop->counter->handOver($one->id, [new PickedPiece('1042')], true)->handed);
    }

    public function testThePiecesReadyAreTakenFromEachItem(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);
        $shop->stockroom->addItem('OLD', 'Old chair', home: 'shelf', id: 'old-chairs');
        $shop->stockroom->receive('old-chairs', 'shelf', 5);
        $shop->catalog->save(new Equipment('chairs', 'Chair', ['chairs', 'old-chairs'], turnaroundMinutes: 60, setAside: 1));

        $first = $shop->out('chairs', 3, Counter::march('10:00', '10:30'));
        $shop->clock->sleep(20 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('chairs', 1), new CountedPiece('old-chairs', 1)]);
        $shop->counter->writeOff($first->id);

        $next = $shop->desk->book(Selection::of('chairs', 3), Counter::march('10:20', '12:00'), 'account-8');

        self::assertSame([], $this->pending($shop, $next));
        self::assertEquals([new HandedPiece('chairs', 'old-chairs', 3)], $shop->counter->handOver($next->id)->handed);
        $shop->rentals->save(Counter::written(Counter::march('10:20', '12:00'), id: 'two-more'));
        self::assertSame(['chairs 0 11:20'], $this->pending($shop, $shop->rental('two-more')));
        self::assertEquals([new HandedPiece('chairs', 'chairs', 1), new HandedPiece('chairs', 'old-chairs', 1)], $shop->counter->handOver('two-more', turnaroundAccepted: true)->handed);
    }

    public function testPiecesThatAreNotThereAreNotATurnaround(): void
    {
        $shop = new Counter();
        $shop->pieces('microphones', 4, turnaround: 15);

        $first = $shop->out('microphones', 3, Counter::march('10:00', '10:10'));
        $next = $shop->desk->book(Selection::of('microphones', 4), Counter::march('10:25', '12:00'), 'account-8');
        $shop->clock->sleep(20 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('microphones', 2)]);

        self::assertSame([], $this->pending($shop, $next));
        self::assertSame(['microphones full {"free":3}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($next->id, turnaroundAccepted: true)));
    }

    public function testDamagedPiecesAreKeptInNotTurnedAround(): void
    {
        $shop = new Counter();
        $shop->pieces('microphones', 4, turnaround: 15);

        $first = $shop->out('microphones', 2, Counter::march('10:00', '10:10'));
        $shop->clock->sleep(20 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('microphones', 2, PieceCondition::Damaged)]);

        $next = $shop->desk->book(Selection::of('microphones', 2), Counter::march('10:20', '12:00'), 'account-8');

        self::assertSame([], $this->pending($shop, $next));
        self::assertSame(RentalStatus::Out, $shop->counter->handOver($next->id)->status);
    }

    public function testEachEquipmentIsWarnedOfOnItsOwn(): void
    {
        $shop = new Counter();
        $shop->pieces('stands', 2);
        $shop->pieces('microphones', 2, turnaround: 15);
        $shop->pieces('lamps', 2, turnaround: 30);

        $selection = new Selection([new RentalLine('stands', 2), new RentalLine('microphones', 2), new RentalLine('lamps', 2)]);
        $first = $shop->counter->handOver($shop->desk->book($selection, Counter::march('10:00', '10:10'), 'account-7')->id);
        $next = $shop->desk->book($selection, Counter::march('10:40', '12:00'), 'account-8');
        $shop->clock->sleep(40 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('stands', 2), new CountedPiece('microphones', 2), new CountedPiece('lamps', 2)]);

        self::assertSame(['microphones 0 10:55', 'lamps 0 11:10'], $this->pending($shop, $next));
        self::assertSame(['microphones full {"free":0}', 'lamps full {"free":0}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($next->id)));
    }

    public function testAnEarlyDepartureIsAcceptedButNeverOverAnotherRental(): void
    {
        $shop = new Counter();
        $shop->pieces('microphones', 4, turnaround: 15);

        $first = $shop->out('microphones', 2, Counter::march('10:00', '10:10'));
        $next = $shop->desk->book(Selection::of('microphones', 4), Counter::march('14:00', '15:00'), 'account-8');
        $between = $shop->desk->book(Selection::of('microphones', 1), Counter::march('12:00', '13:00'), 'account-9');
        $shop->counter->takeBack($first->id, [new CountedPiece('microphones', 2)]);
        $shop->clock->sleep(60);

        self::assertSame(['microphones full {"free":3}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($next->id, turnaroundAccepted: true)));
        $shop->desk->cancel($between->id);
        self::assertSame(['microphones full {"free":2}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($next->id)));
        self::assertSame(RentalStatus::Out, $shop->counter->handOver($next->id, turnaroundAccepted: true)->status);
    }

    /**
     * Pieces back at 10:20 instead of 10:05, and a rental of all four that starts then.
     */
    private function afterALateReturn(Counter $shop, int $pieces): Rental
    {
        $first = $shop->out('microphones', $pieces, Counter::march('10:00', '10:05'));
        $next = $shop->desk->book(Selection::of('microphones', 4), Counter::march('10:20', '12:00'), 'account-8');
        $shop->clock->sleep(20 * 60);
        $shop->counter->takeBack($first->id, [new CountedPiece('microphones', $pieces)]);

        return $next;
    }

    /**
     * @param list<PickedPiece> $picked
     *
     * @return list<string> the equipment, its pieces ready and when all are
     */
    private function pending(Counter $shop, Rental $rental, array $picked = []): array
    {
        return array_map(
            static fn (RentalRefusal $refusal): string => \sprintf('%s %s %s', $refusal->equipment, json_encode($refusal->violation->parameters['free'], \JSON_THROW_ON_ERROR), $refusal->readyAt?->format('H:i')),
            $shop->counter->turnaroundPending($rental->id, $picked),
        );
    }
}
