<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use DateTimeZone;
use Override;
use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentCatalog;
use Phil\EquipmentRental\Event\RentalExpired;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\EquipmentRental\HandedPiece;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\Occupation;
use Phil\EquipmentRental\OccupationKind;
use Phil\EquipmentRental\PickedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalCounter;
use Phil\EquipmentRental\RentalDecision;
use Phil\EquipmentRental\RentalDeposits;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalLock;
use Phil\EquipmentRental\RentalRefusal;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\Rule\CounterHours;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Settlement;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Reservation\BookingRequest;
use Phil\Reservation\Contract\Availability;
use Phil\Reservation\Contract\Rule;
use Phil\Reservation\Interval;
use Phil\Reservation\Rule\MaximumAdvance;
use Phil\Reservation\Violation;
use Phil\Reservation\ViolationCode;
use Phil\Stockroom\Place;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The edges of the rules: the second a span touches another, the pieces that are short by one, several equipments of
 * which one only is refused, and an application that listens to no event.
 */
#[CoversClass(Accessory::class)]
#[CoversClass(CounterHours::class)]
#[CoversClass(Equipment::class)]
#[CoversClass(EquipmentCatalog::class)]
#[CoversClass(Kit::class)]
#[CoversClass(LateFee::class)]
#[CoversClass(Rental::class)]
#[CoversClass(RentalAvailability::class)]
#[CoversClass(RentalCounter::class)]
#[CoversClass(RentalDeposits::class)]
#[CoversClass(RentalDesk::class)]
#[CoversClass(RentalLock::class)]
#[CoversClass(RentalRefused::class)]
#[CoversClass(RentalShop::class)]
#[CoversClass(Settlement::class)]
final class BoundsTest extends TestCase
{
    public function testNothingAsksForAnEventDispatcher(): void
    {
        $shop = new Counter(listening: false);
        $shop->pieces('chairs', 9, lateFee: new LateFee(Counter::cad(100)));
        $shop->catalog->attach('room', [new Accessory('chairs')]);

        $kept = $shop->desk->hold(Selection::of('chairs'), Counter::march('11:00', '12:00'), 'account-7');
        $shop->desk->confirm($kept->id);
        $shop->desk->reschedule($kept->id, Counter::march('10:00', '12:00'));
        $shop->desk->cancel($shop->desk->book(Selection::of('chairs'), Counter::march('11:00', '12:00'), 'account-7')->id);
        $shop->desk->bookAccessories('room', 'room-1', Counter::march('11:00', '12:00'), 'account-7', hold: true);
        self::assertCount(1, $shop->desk->confirmFor('room-1'));
        self::assertCount(1, $shop->desk->rescheduleFor('room-1', Counter::march('12:00', '13:00')));
        self::assertCount(1, $shop->desk->cancelFor('room-1'));
        $shop->desk->hold(Selection::of('chairs'), Counter::march('14:00', '15:00'), 'account-7');
        $shop->counter->handOver($kept->id);
        $shop->clock->sleep(3 * 3600);
        self::assertSame(1, $shop->desk->expireHolds());
        $shop->counter->takeBack($kept->id, [new CountedPiece('chairs')]);

        self::assertTrue($shop->deposits->settle($kept->id)->isSettled());
    }

    public function testTheListsHaveALengthByDefault(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);

        for ($number = 1; $number <= 501; ++$number) {
            $id = \sprintf('rental-%03d', $number);
            $shop->rentals->save(Counter::written(Counter::march('11:00', '12:00'), RentalStatus::Held, id: $id, holdExpiresAt: Counter::at('2027-03-01 09:00')));
        }

        self::assertSame(500, $shop->desk->expireHolds());
        self::assertSame(1, $shop->desk->expireHolds());
        self::assertCount(501, array_filter($shop->events->flush(), static fn (object $event): bool => $event instanceof RentalExpired));

        for ($number = 1; $number <= 101; ++$number) {
            $rental = Counter::written(Counter::march('11:00', '12:00'), id: 'rental-'.$number);
            $shop->rentals->save($rental);
        }

        self::assertCount(100, $shop->counter->toPrepare(Counter::march('10:00', '12:00')));

        for ($number = 1; $number <= 101; ++$number) {
            $shop->rentals->save($shop->rental('rental-'.$number)->handOver([new HandedPiece('chairs', 'chairs', 2)], Counter::at(Counter::NOW)));
        }

        $shop->clock->sleep(3 * 3600);
        self::assertCount(100, $shop->counter->overdue());
    }

    public function testAnotherSpanIsLookedForOverNinetyDays(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);
        $shop->rentals->save(Counter::written(Counter::span('2027-03-01 12:00', '2027-05-30 13:00')));

        $asked = Counter::march('12:00', '13:00');

        // 90 days of 24 hours after 12:00: the clocks moved an hour ahead in between.
        self::assertEquals(Counter::span('2027-05-30 13:00', '2027-05-30 14:00'), $shop->availability->next(Selection::of('chairs'), $asked));
        self::assertEquals(Counter::span('2027-05-30 13:00', '2027-05-30 14:00'), $shop->availability->answer('chairs', $asked)->next);

        $shop->rentals->save(Counter::written(Counter::span('2027-03-01 12:00', '2027-05-30 13:01')));
        self::assertNull($shop->availability->next(Selection::of('chairs'), $asked));
        self::assertNull($shop->availability->answer('chairs', $asked)->next);

        // A minute earlier, the hour that starts then would end a minute after the ninety days.
        $shop->rentals->save(Counter::written(Counter::span('2027-03-01 11:00', '2027-05-30 13:00')));
        self::assertNull($shop->availability->next(Selection::of('chairs'), Counter::march('11:59', '12:59')));
    }

    public function testASpanOfAMinuteAndASecondTakesTwoMinutes(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);
        $shop->rentals->save(Counter::written(Counter::march('12:00', '13:00')));

        self::assertEquals(Counter::march('13:00', '13:02'), $shop->availability->next(Selection::of('chairs'), Counter::span('2027-03-01 12:00:00', '2027-03-01 12:01:01')));
    }

    public function testEveryEquipmentShortIsNamed(): void
    {
        $shop = new Counter();
        $shop->pieces('lamps', 1);
        $shop->pieces('chairs', 2);
        $shop->catalog->setAside('lamps', 1);
        $shop->rentals->save(Counter::written(Counter::march('12:00', '13:00')));

        $decision = $shop->availability->check(new Selection([new RentalLine('lamps'), new RentalLine('chairs')]), Counter::march('12:00', '13:00'));
        self::assertSame(['lamps quantity {"max":0}', 'chairs full {"free":0}'], Counter::reasons($decision));
        self::assertSame(['rental-1'], $decision->refusals[1]->conflicts);
    }

    public function testARentalInTheWayTwiceIsNamedOnce(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4, turnaround: 60);

        $first = $shop->out('chairs', 3, Counter::march('10:00', '10:30'));
        $shop->clock->sleep(1);
        $shop->counter->takeBack($first->id, [new CountedPiece('chairs')]);

        $second = $shop->desk->book(Selection::of('chairs'), Counter::march('10:01', '12:00'), 'account-8');

        $conflicts = $shop->availability->check(Selection::of('chairs', 4), Counter::march('10:10', '11:00'))->refusals[0]->conflicts;
        self::assertArrayHasKey(1, $conflicts, 'a list');
        self::assertEqualsCanonicalizing([$first->id, $second->id], $conflicts);
    }

    public function testTheRulesCountFromTheMomentGiven(): void
    {
        $asked = new class implements Rule {
            /** @var list<string> */
            public array $moments = [];

            #[Override]
            public function check(BookingRequest $request, DateTimeZone $timezone): ?Violation
            {
                $this->moments[] = $request->requestedAt->format('H:i');

                return null;
            }
        };
        $shop = new Counter(new RentalShop(Counter::zone(), rules: [$asked]));

        $shop->availability->follows(Counter::march('12:00', '13:00'), Counter::at('2027-03-01 08:00'));
        $shop->availability->follows(Counter::march('12:00', '13:00'));

        self::assertSame(['08:00', '10:00'], $asked->moments);
    }

    public function testARentalKeptAsLongAsBeforeIsNotAsked(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);

        $rental = $shop->out('chairs', 2, Counter::march('10:00', '12:00'));

        self::assertTrue($shop->availability->extension($rental, $rental->interval)->allowed());
    }

    public function testTheTimeToPrepareTheNextRentalIsNotLent(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2, preparation: 60);

        $rental = $shop->out('chairs', 2, Counter::march('10:00', '12:00'));
        $shop->desk->book(Selection::of('chairs', 2), Counter::march('15:00', '16:00'), 'account-8');

        self::assertTrue($shop->availability->extension($rental, Counter::march('10:00', '14:00'))->allowed());
        self::assertSame(['chairs full {"free":0}'], Counter::reasons($shop->availability->extension($rental, Counter::march('10:00', '14:01'))));
    }

    public function testOnlyTheTimeAddedIsAskedFor(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2, turnaround: 15);

        $rental = $shop->out('chairs', 2, Counter::march('10:00', '12:00'));
        $shop->rentals->save(Counter::written(Counter::march('11:30', '12:00'), id: 'before'));

        self::assertTrue($shop->availability->extension($rental, Counter::march('10:00', '13:00'))->allowed());

        $shop->rentals->save(Counter::written(Counter::march('13:00', '13:30'), id: 'after'));
        self::assertTrue($shop->availability->extension($rental, Counter::march('10:00', '12:45'))->allowed());
        self::assertSame(['after'], $shop->availability->extension($rental, Counter::march('10:00', '13:00'))->refusals[0]->conflicts);
    }

    public function testARentalNotCollectedWaitsThroughItsTurnaround(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2, turnaround: 30);

        $rental = $shop->out('chairs', 2, Counter::march('10:00', '11:00'));
        $shop->rentals->save(Counter::written(Counter::march('12:30', '13:00'), id: 'waiting'));
        $shop->clock->sleep(3 * 3600 + 300);

        self::assertSame(['waiting'], $shop->availability->extension($rental, Counter::march('10:00', '14:00'))->refusals[0]->conflicts ?? null);
    }

    public function testARentalKeptIsRefusedWithNoPieceLeft(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 6, turnaround: 60);

        $rental = $shop->out('chairs', 1, Counter::march('10:00', '12:00'));
        $late = $shop->out('chairs', 3, Counter::march('10:00', '11:30'));
        $shop->rentals->save(Counter::written(Counter::march('12:00', '15:00'), lines: [new RentedLine('chairs', 9)], id: 'waiting'));
        $shop->clock->sleep(2 * 3600 + 60);
        $shop->counter->takeBack($late->id, [new CountedPiece('chairs')]);

        $refusal = $shop->availability->extension($rental, Counter::march('10:00', '14:00'))->refusals[0];
        self::assertSame(['free' => 0], $refusal->violation->parameters);
        self::assertArrayHasKey(1, $refusal->conflicts, 'a list');
        self::assertEqualsCanonicalizing([$late->id, 'waiting'], $refusal->conflicts);
    }

    public function testTheTermsOfAnEquipmentUnknownAreNotGuessed(): void
    {
        $shop = new Counter();
        $rental = Counter::written(Counter::march('10:00', '12:00'))->handOver([new HandedPiece('chairs', 'chairs', 2)], Counter::at(Counter::NOW));

        $this->expectException(UnknownRental::class);
        $shop->availability->extension($rental, Counter::march('10:00', '13:00'));
    }

    public function testThePreparationOfTheCalendarLastsItsMinutes(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2, preparation: 60, turnaround: 30);
        $shop->desk->book(Selection::of('chairs'), Counter::march('12:00', '13:00'), 'account-7');

        $written = array_map(
            static fn (Occupation $occupation): array => [$occupation->kind, $occupation->interval->start->format('H:i'), $occupation->interval->end->format('H:i')],
            $shop->availability->occupations('chairs', Counter::march('09:00', '18:00')),
        );
        self::assertSame([[OccupationKind::Preparation, '11:00', '12:00'], [OccupationKind::Rented, '12:00', '13:00'], [OccupationKind::Turnaround, '13:00', '13:30']], $written);
    }

    public function testWhatIsThereCountsEveryItemAndLeavesOutThePiecesAside(): void
    {
        $shop = new Counter();
        $this->twoItems($shop, 2, 3);
        $rental = $shop->desk->book(Selection::of('chairs'), Counter::march('10:00', '12:00'), 'account-7');

        self::assertSame(5, $shop->counter->preparation($rental->id)[0]->available);
        $shop->catalog->setAside('chairs', 5);
        self::assertSame(0, $shop->counter->preparation($rental->id)[0]->available);
        $shop->catalog->setAside('chairs', 7);
        self::assertSame(0, $shop->counter->preparation($rental->id)[0]->available);
        self::assertSame(['chairs full {"free":0}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($rental->id)));
    }

    public function testAHoldIsNotHandedOver(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);

        $held = $shop->desk->hold(Selection::of('chairs'), Counter::march('10:00', '12:00'), 'account-7');

        $shop->clock->sleep(3 * 3600);
        self::assertSame('A rental held is not handed over.', Counter::invalid(static fn (): Rental => $shop->counter->handOver($held->id)), 'even when its span is over');
    }

    public function testTheRentalsThatTouchTheTimeAddedAreNotInItsWay(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2, preparation: 10, turnaround: 15);

        $rental = $shop->out('chairs', 2, Counter::march('10:00', '12:00'));
        $shop->rentals->save(Counter::written(Counter::march('11:30', '12:00'), id: 'before'));
        $shop->rentals->save(Counter::written(Counter::march('12:40', '12:50'), id: 'between'));
        $shop->rentals->save(Counter::written(Counter::march('13:25', '14:00'), id: 'after'));

        self::assertSame(['between'], $shop->availability->extension($rental, Counter::march('10:00', '13:00'))->refusals[0]->conflicts);
    }

    public function testThePiecesOthersWillBringBackAreCountedOn(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->out('chairs', 2, Counter::march('10:00', '12:00'));
        $shop->out('chairs', 2, Counter::march('10:00', '12:30'));
        $shop->desk->book(Selection::of('chairs', 2), Counter::march('13:00', '14:00'), 'account-8');

        self::assertTrue($shop->availability->extension($rental, Counter::march('10:00', '14:00'))->allowed());
    }

    public function testARentalMovedFollowsTheRulesAgain(): void
    {
        $shop = new Counter(new RentalShop(Counter::zone(), rules: [new MaximumAdvance(60 * 24)]));
        $shop->pieces('chairs', 2);

        $rental = $shop->desk->book(Selection::of('chairs'), Counter::march('11:00', '12:00'), 'account-7');

        $this->expectException(RentalRefused::class);
        $shop->desk->reschedule($rental->id, Counter::march('08 11:00', '08 12:00'));
    }

    public function testTwoRentalsOfOneOrderAreTwo(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);

        $book = static fn (): string => $shop->desk->book(Selection::of('chairs'), Counter::march('11:00', '12:00'), 'account-7', 'order-1')->id;

        self::assertNotSame($book(), $book());
    }

    public function testEveryRentalOfAReservationFollowsIt(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 9);
        $shop->catalog->attach('room', [new Accessory('chairs')]);

        $hold = static fn (string $start, string $end): ?Rental => $shop->desk->bookAccessories('room', 'room-1', Counter::march($start, $end), 'account-7', hold: true);
        $hold('11:00', '12:00');
        $last = $hold('12:00', '13:00');

        $shop->clock->sleep(31 * 60);
        self::assertSame([$last?->id], array_map(static fn (Rental $rental): string => $rental->id, $shop->desk->confirmFor('room-1')), 'of the holds expired, the last one');

        $hold('14:00', '15:00');
        $hold('15:00', '16:00');
        self::assertCount(2, $shop->desk->confirmFor('room-1'));
        self::assertCount(3, $shop->desk->rescheduleFor('room-1', Counter::march('16:00', '17:00')));
    }

    public function testTheOldRentalsAreForgottenFiveHundredAtOnce(): void
    {
        $shop = new Counter();

        for ($number = 1; $number <= 501; ++$number) {
            $shop->rentals->save(Counter::written(Counter::march('11:00', '12:00'), id: 'rental-'.$number)->cancel(Counter::at('2027-01-01 10:00')));
        }

        self::assertCount(500, $shop->desk->forget(Counter::at('2027-01-15 10:00')));
        self::assertCount(1, $shop->desk->forget(Counter::at('2027-01-15 10:00')));
    }

    public function testARentalClosedAtNoMomentIsNotSettled(): void
    {
        self::assertFalse(Counter::written(Counter::march('11:00', '12:00'), RentalStatus::Cancelled)->isSettled());
    }

    public function testADepositThatIsNoLongerAskedForIsNotKept(): void
    {
        $shop = new Counter();
        $shop->rentals->save(Counter::written(Counter::march('11:00', '12:00'), lines: [new RentedLine('chairs', 1, Counter::cad(500))]));
        $shop->rentals->before = static function () use ($shop): void {
            $shop->rentals->save(Counter::written(Counter::march('11:00', '12:00')));
        };

        self::assertSame('The deposit of the rental changed in the meantime: try again.', Counter::invalid(static fn (): Rental => $shop->deposits->hold('rental-1')));
    }

    public function testPiecesPromisedUntilThePreparationDoNotLeaveBeforeIt(): void
    {
        $shop = new Counter();
        $shop->pieces('lamps', 2, preparation: 240);
        $shop->pieces('chairs', 2, preparation: 60);
        $shop->rentals->save(Counter::written(Counter::march('10:00', '11:00'), id: 'not-collected'));

        $rental = $shop->desk->book(new Selection([new RentalLine('lamps'), new RentalLine('chairs')]), Counter::march('12:00', '13:00'), 'account-7');
        $shop->clock->sleep(3600 - 30);

        // The lamps are in their preparation already, the chairs in thirty seconds.
        self::assertSame(['chairs full {"free":0}'], Counter::refusals(static fn (): Rental => $shop->counter->handOver($rental->id)));
        $shop->clock->sleep(30);
        self::assertSame(RentalStatus::Out, $shop->counter->handOver($rental->id)->status);
    }

    public function testPiecesOfSeveralEquipmentsArePickedByHand(): void
    {
        $shop = new Counter();
        $shop->units('cameras', ['c-1', 'c-2']);
        $shop->units('lenses', ['l-1', 'l-2']);

        $rental = $shop->desk->book(new Selection([new RentalLine('cameras'), new RentalLine('lenses')]), Counter::march('10:00', '12:00'), 'account-7');

        self::assertEquals(
            [new HandedPiece('cameras', 'c-2', 1), new HandedPiece('lenses', 'l-2', 1)],
            $shop->counter->handOver($rental->id, [new PickedPiece('l-2'), new PickedPiece('c-2')])->handed,
        );
    }

    public function testNoMorePiecesLeaveThanAnItemHas(): void
    {
        $shop = new Counter();
        $this->twoItems($shop, 1, 5);

        self::assertEquals([new HandedPiece('chairs', 'chairs', 1), new HandedPiece('chairs', 'old-chairs', 2)], $shop->out('chairs', 3, Counter::march('10:00', '12:00'))->handed);
    }

    public function testTheNumberReadyIsTheOneNotTurning(): void
    {
        $shop = new Counter();
        $this->twoItems($shop, 2, 1, turnaround: 60);
        $first = $shop->out('chairs', 3, Counter::march('10:00', '10:05'));
        $next = Counter::written(Counter::march('10:10', '12:00'), lines: [new RentedLine('chairs', 2)], id: 'next');
        $shop->rentals->save($next);
        $shop->clock->sleep(600);
        $shop->counter->takeBack($first->id, [new CountedPiece('chairs', 2), new CountedPiece('old-chairs')]);

        $shop->catalog->setAside('chairs', 1);
        self::assertSame(['chairs 0'], $this->pending($shop, 'next'));

        // Two pieces are left to offer to a rental of three: the third is not there, whatever the turnaround.
        $shop->rentals->save(Counter::written(Counter::march('10:10', '12:00'), lines: [new RentedLine('chairs', 3)], id: 'three'));
        self::assertSame([], $this->pending($shop, 'three'));
        self::assertSame(['chairs 0'], $this->pending($shop, 'three', [new PickedPiece('chairs', 2), new PickedPiece('old-chairs')]), 'a choice made by hand takes the pieces aside');

        $shop->catalog->setAside('chairs', 0);
        self::assertEquals([new HandedPiece('chairs', 'chairs', 2), new HandedPiece('chairs', 'old-chairs', 1)], $shop->counter->handOver('three', turnaroundAccepted: true)->handed);
    }

    public function testThePiecesReadyLeaveBeforeThoseOfTheOtherItem(): void
    {
        $shop = new Counter();
        $this->twoItems($shop, 2, 2, turnaround: 60);
        $first = $shop->desk->book(Selection::of('chairs', 3), Counter::march('10:00', '10:05'), 'account-7');
        $shop->counter->handOver($first->id, [new PickedPiece('chairs'), new PickedPiece('old-chairs', 2)]);
        $shop->clock->sleep(600);
        $shop->counter->takeBack($first->id, [new CountedPiece('chairs'), new CountedPiece('old-chairs', 2)]);
        $shop->rentals->save(Counter::written(Counter::march('10:10', '12:00'), lines: [new RentedLine('chairs', 3)], id: 'three'));

        self::assertEquals([new HandedPiece('chairs', 'chairs', 2), new HandedPiece('chairs', 'old-chairs', 1)], $shop->counter->handOver('three', turnaroundAccepted: true)->handed);
    }

    public function testAPieceLostInItsTurnaroundTakesNothingFromTheOthers(): void
    {
        $shop = new Counter();
        $this->twoItems($shop, 1, 5, turnaround: 60);
        $first = $shop->out('chairs', 1, Counter::march('10:00', '10:05'));
        $shop->clock->sleep(600);
        $shop->counter->takeBack($first->id, [new CountedPiece('chairs')]);
        $shop->stockroom->lose('chairs', Place::container('shelf'));
        $shop->rentals->save(Counter::written(Counter::march('10:10', '12:00'), id: 'two'));

        self::assertSame(['chairs 1'], $this->pending($shop, 'two', [new PickedPiece('chairs'), new PickedPiece('old-chairs')]));
    }

    public function testThePiecesPickedReadyAreAddedUp(): void
    {
        $shop = new Counter();
        $this->twoItems($shop, 2, 5, turnaround: 60);
        $first = $shop->desk->book(Selection::of('chairs', 5), Counter::march('10:00', '10:05'), 'account-7');
        $shop->counter->handOver($first->id, [new PickedPiece('old-chairs', 5)]);
        $shop->clock->sleep(600);
        $shop->counter->takeBack($first->id, [new CountedPiece('old-chairs', 5)]);

        $line = static fn (int $quantity): array => [new RentedLine('chairs', $quantity)];
        $shop->rentals->save(Counter::written(Counter::march('10:10', '12:00'), lines: $line(3), id: 'three'));
        $shop->rentals->save(Counter::written(Counter::march('10:10', '12:00'), lines: $line(8), id: 'eight'));

        self::assertSame(['chairs 2'], $this->pending($shop, 'three', [new PickedPiece('chairs', 2), new PickedPiece('old-chairs')]));
        self::assertSame(['chairs 2'], $this->pending($shop, 'three', [new PickedPiece('chairs', 3)]), 'two are there');
        self::assertSame([], $this->pending($shop, 'eight', [new PickedPiece('chairs', 2), new PickedPiece('old-chairs', 6)]), 'seven are there');
        $shop->stockroom->receive('chairs', 'shelf');
        self::assertSame(['chairs 3'], $this->pending($shop, 'eight', [new PickedPiece('chairs', 3), new PickedPiece('old-chairs', 5)]));
    }

    public function testAPieceBackTheSecondItLeftIsInItsTurnaround(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2, turnaround: 15);

        $first = $shop->out('chairs', 2, Counter::march('12:00', '13:00'));
        $shop->counter->takeBack($first->id, [new CountedPiece('chairs', 2)]);
        $shop->rentals->save(Counter::written(Counter::march('10:00', '12:00'), id: 'next'));

        self::assertSame(['chairs 0'], $this->pending($shop, 'next'));
    }

    public function testAPieceIsBackFromTheSecondItComesBack(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2, turnaround: 15);

        $first = $shop->out('chairs', 2, Counter::march('10:00', '13:00'));
        $shop->clock->sleep(600);
        $shop->counter->takeBack($first->id, [new CountedPiece('chairs', 2)]);

        self::assertSame(2, $shop->availability->free('chairs', Counter::march('10:10', '10:20'), turnarounds: false));
        self::assertSame(0, $shop->availability->free('chairs', Counter::march('10:10', '10:20')));
    }

    public function testALostPieceDoesNotKeepTheOthersFromComingBack(): void
    {
        $shop = new Counter();
        $this->twoItems($shop, 1, 1);
        $shop->stockroom->addContainer('Attic', id: 'attic');
        $rental = $shop->out('chairs', 2, Counter::march('10:00', '12:00'));
        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs', 1, PieceCondition::Lost), new CountedPiece('old-chairs')], 'attic');

        self::assertSame(1, $shop->stockroom->available('old-chairs'));
        self::assertSame(0, $shop->stockroom->available('chairs'));
    }

    public function testEveryItemGoesBackToTheContainerNamed(): void
    {
        $shop = new Counter();
        $this->twoItems($shop, 1, 1);
        $shop->stockroom->addContainer('Attic', id: 'attic');
        $rental = $shop->out('chairs', 2, Counter::march('10:00', '12:00'));
        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs'), new CountedPiece('old-chairs')], 'attic');

        foreach (['chairs', 'old-chairs'] as $item) {
            self::assertEquals(Place::container('attic'), $shop->stockroom->holdings($item)[0]->place, $item);
        }
    }

    public function testAnItemUnknownToTheStockroomDoesNotComeBack(): void
    {
        $shop = new Counter();
        $shop->rentals->save(Counter::written(Counter::march('10:00', '12:00'))->handOver([new HandedPiece('chairs', 'gone', 2)], Counter::at(Counter::NOW)));

        $this->expectException(UnknownRental::class);
        $shop->counter->takeBack('rental-1', [new CountedPiece('gone', 2)]);
    }

    public function testTheCounterIsOpenAtTheFirstSecondAndAtTheLast(): void
    {
        $hours = new CounterHours(new class implements Availability {
            #[Override]
            public function windows(Interval $period): array
            {
                return [Counter::march('09:00', '17:00'), Counter::march('02 09:00', '02 17:00')];
            }
        });
        $check = static fn (string $start, string $end): ?ViolationCode => $hours->check(new BookingRequest(Counter::span('2027-03-'.$start, '2027-03-'.$end), Counter::at(Counter::NOW)), Counter::zone())?->code;

        self::assertNull($check('01 16:59:59', '02 09:00:01'));
        self::assertSame(ViolationCode::Unavailable, $check('01 17:00:00', '02 09:00:01'));
        self::assertSame(ViolationCode::Unavailable, $check('01 16:59:59', '02 09:00:00'));
    }

    public function testAHoldLastsThirtyMinutesByDefault(): void
    {
        self::assertSame(30, new RentalShop()->holdMinutes);
    }

    public function testARefusalSaysWhereItsReasonsAre(): void
    {
        self::assertSame('The rental is refused: its decision gives the reasons.', new RentalRefused(new RentalDecision([new RentalRefusal(new Violation(ViolationCode::Full))]))->getMessage());
    }

    public function testASettlementTakesNoNegativeDeposit(): void
    {
        self::assertSame(
            'The amounts of a settlement are not negative and are in one currency.',
            Counter::invalid(static fn (): Settlement => new Settlement(Counter::cad(-1), Counter::cad(0), Counter::cad(0))),
        );
    }

    public function testTheLinesOfARentalAreChosenAnew(): void
    {
        $lines = Counter::written(Counter::march('10:00', '12:00'))->selection()->lines;

        self::assertContainsOnlyInstancesOf(RentalLine::class, $lines);
        self::assertSame(['chairs', 2], [$lines[0]->equipment, $lines[0]->quantity]);
    }

    public function testTheEquipmentsAreLockedOnceInOneOrder(): void
    {
        $shop = new Counter();

        foreach (['tables', 'chairs', 'lamps'] as $equipment) {
            $shop->pieces($equipment, 2);
        }

        $rental = $shop->desk->book(new Selection([new RentalLine('tables'), new RentalLine('chairs')]), Counter::march('11:00', '12:00'), 'account-7');
        $before = \count($shop->rentals->locks);
        $shop->desk->reschedule($rental->id, Counter::march('11:00', '12:00'), new Selection([new RentalLine('tables'), new RentalLine('lamps')]));

        self::assertSame([['chairs', 'lamps', 'tables']], \array_slice($shop->rentals->locks, $before));
        self::assertSame([], new RentalLock($shop->rentals)->changeAll([], static fn (Rental $rental): Rental => $rental, ['chairs']));
        self::assertCount($before + 1, $shop->rentals->locks, 'nothing to change locks nothing');
    }

    public function testTheCatalogLocksTheEquipmentItChanges(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);
        $shop->catalog->change('chairs', static fn (Equipment $equipment): Equipment => $equipment);
        $shop->catalog->setAside('chairs', 1);
        $shop->catalog->repaired('chairs');

        self::assertSame([['chairs'], ['chairs'], ['chairs'], ['chairs']], $shop->rentals->locks);
    }

    public function testTheLateFeesOfTheLinesAreAddedUp(): void
    {
        $fee = new LateFee(Counter::cad(100));
        $lines = [new RentedLine('lamps', 1), new RentedLine('chairs', 1, lateFee: $fee), new RentedLine('tables', 2, lateFee: $fee)];
        $rental = Counter::written(Counter::march('10:00', '12:00'), lines: $lines)
            ->handOver([new HandedPiece('lamps', 'lamps', 1), new HandedPiece('chairs', 'chairs', 1), new HandedPiece('tables', 'tables', 2)], Counter::at(Counter::NOW));

        self::assertEquals(Counter::cad(300), $rental->lateFee(Counter::at('2027-03-01 12:01')));
        self::assertEquals(Counter::cad(300), $rental->lateFee(Counter::at('2027-03-02 12:00')));
        self::assertEquals(Counter::cad(600), $rental->lateFee(Counter::at('2027-03-02 12:01')));
    }

    public function testAnEquipmentAsksForNothingByDefault(): void
    {
        $equipment = new Equipment('chairs', 'Chair', ['chairs', 'chairs', 'old-chairs']);

        self::assertSame([0, 0, 0], [$equipment->preparationMinutes, $equipment->turnaroundMinutes, $equipment->setAside]);
        self::assertSame(['chairs', 'old-chairs'], $equipment->items);
        self::assertEquals([new RentalLine('chairs', 2)], new Kit('kit', 'Kit', [new RentalLine('chairs', 2)])->lines());
    }

    /**
     * An equipment made of two items: `chairs`, taken first, and `old-chairs`.
     */
    private function twoItems(Counter $shop, int $new, int $old, int $turnaround = 0): void
    {
        $shop->pieces('chairs', $new);
        $shop->stockroom->addItem('OLD', 'Old chair', home: 'shelf', id: 'old-chairs');
        $shop->stockroom->receive('old-chairs', 'shelf', $old);
        $shop->catalog->save(new Equipment('chairs', 'Chair', ['chairs', 'old-chairs'], turnaroundMinutes: $turnaround));
    }

    /**
     * @param list<PickedPiece> $picked
     *
     * @return list<string>
     */
    private function pending(Counter $shop, string $rental, array $picked = []): array
    {
        return array_map(static fn (RentalRefusal $refusal): string => \sprintf('%s %d', $refusal->equipment, $refusal->violation->parameters['free'] ?? -1), $shop->counter->turnaroundPending($rental, $picked));
    }
}
