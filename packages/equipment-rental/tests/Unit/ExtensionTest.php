<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Rule\DurationLimits;
use Phil\Reservation\Rule\MaximumAdvance;
use Phil\Reservation\Rule\MinimumNotice;
use Phil\Stockroom\ItemCondition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A rental that left, kept longer or brought back earlier.
 */
#[CoversClass(Rental::class)]
#[CoversClass(RentalAvailability::class)]
#[CoversClass(RentalDesk::class)]
final class ExtensionTest extends TestCase
{
    public function testItIsKeptLongerWhenNobodyWaitsEvenIfTheStockDropped(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 10);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '12:00'));
        $shop->catalog->setAside('chairs', 8);

        self::assertEquals(Counter::march('10:00', '14:00'), $shop->desk->reschedule($rental->id, Counter::march('10:00', '14:00'))->interval);
        self::assertSame(RentalStatus::Out, $shop->rental($rental->id)->status);
    }

    public function testAUnitRetiredWhileItIsOutIsKeptLonger(): void
    {
        $shop = new Counter();
        $shop->units('projectors', ['p-1', 'p-2']);

        $rental = $shop->out('projectors', 1, Counter::march('10:00', '12:00'));
        $shop->desk->book(Selection::of('projectors'), Counter::march('13:00', '15:00'), 'account-8');
        $shop->stockroom->setCondition('p-1', ItemCondition::Retired);

        // The other renter gets the projector on the shelf.
        self::assertTrue($shop->availability->extension($rental, Counter::march('10:00', '14:00'))->allowed());

        $shop->stockroom->setCondition('p-2', ItemCondition::NeedsRepair);
        self::assertSame(['projectors full {"free":0}'], Counter::reasons($shop->availability->extension($rental, Counter::march('10:00', '14:00'))));
    }

    public function testAnotherRentalThatWaitsForThePiecesRefusesIt(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 10);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '12:00'));
        $waiting = $shop->desk->book(Selection::of('chairs'), Counter::march('13:00', '15:00'), 'account-8');
        $shop->catalog->setAside('chairs', 6);
        $shop->events->flush();

        self::assertSame(['chairs full {"free":3}'], Counter::refusals(static fn (): Rental => $shop->desk->reschedule($rental->id, Counter::march('10:00', '13:01'))));
        self::assertSame([$waiting->id], $shop->availability->extension($rental, Counter::march('10:00', '13:01'))->refusals[0]->conflicts);
        self::assertEquals(Counter::march('10:00', '12:00'), $shop->rental($rental->id)->interval);
        self::assertSame([], $shop->events->flush());

        self::assertEquals(Counter::march('10:00', '13:00'), $shop->desk->reschedule($rental->id, Counter::march('10:00', '13:00'))->interval);
    }

    public function testAHoldWaitsForThePiecesUntilItExpires(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '12:00'));
        $shop->desk->hold(Selection::of('chairs'), Counter::march('13:00', '15:00'), 'account-8');
        $longer = Counter::march('10:00', '14:00');

        self::assertFalse($shop->availability->extension($rental, $longer)->allowed());
        $shop->clock->sleep(1_800);
        self::assertTrue($shop->availability->extension($rental, $longer)->allowed());
    }

    public function testAnotherRentalAlreadyOutWaitsForNothing(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 10);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '12:00'));
        $shop->out('chairs', 4, Counter::march('10:00', '16:00'));
        $shop->catalog->setAside('chairs', 8);

        self::assertTrue($shop->availability->extension($rental, Counter::march('10:00', '14:00'))->allowed());
    }

    public function testOnlyThePiecesStillOutCount(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 10);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '12:00'));
        $shop->desk->book(Selection::of('chairs', 8), Counter::march('13:00', '15:00'), 'account-8');
        $longer = Counter::march('10:00', '14:00');
        self::assertSame(['chairs full {"free":2}'], Counter::reasons($shop->availability->extension($rental, $longer)));

        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs', 2)]);
        self::assertTrue($shop->availability->extension($shop->rental($rental->id), $longer)->allowed());

        // One of the two brought back turns out to be damaged later on.
        $shop->catalog->setAside('chairs', 1);
        self::assertSame(['chairs full {"free":1}'], Counter::reasons($shop->availability->extension($shop->rental($rental->id), $longer)));
    }

    public function testTheTurnaroundIsKeptBeforeTheNextRental(): void
    {
        $shop = new Counter();
        $shop->pieces('sound', 1, preparation: 30, turnaround: 60);

        $rental = $shop->out('sound', 1, Counter::march('10:00', '12:00'));
        $shop->desk->book(Selection::of('sound'), Counter::march('15:00', '16:00'), 'account-8');

        self::assertTrue($shop->availability->extension($rental, Counter::march('10:00', '13:30'))->allowed());
        self::assertFalse($shop->availability->extension($rental, Counter::march('10:00', '13:31'))->allowed());
    }

    public function testALateRentalIsKeptLongerUntilSomeoneWaits(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '12:00'));
        $shop->desk->book(Selection::of('chairs'), Counter::march('14:00', '15:00'), 'account-8');
        $shop->clock->sleep(3 * 3_600);

        self::assertTrue($shop->availability->extension($rental, Counter::march('10:00', '14:00'))->allowed());
        self::assertFalse($shop->availability->extension($rental, Counter::march('10:00', '14:01'))->allowed());

        // The other renter should have the chairs by now.
        $shop->clock->sleep(3_600 + 1_800);
        self::assertFalse($shop->availability->extension($rental, Counter::march('10:00', '14:45'))->allowed());
    }

    public function testAnEarlierEndIsAlwaysPossible(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '14:00'));
        $shop->desk->book(Selection::of('chairs', 4), Counter::march('14:00', '15:00'), 'account-8');

        self::assertEquals(Counter::march('10:00', '12:00'), $shop->desk->reschedule($rental->id, Counter::march('10:00', '12:00'))->interval);
        self::assertSame(4, $shop->availability->free('chairs', Counter::march('12:00', '14:00')));
    }

    public function testOnlyItsEndChanges(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->out('chairs', 1, Counter::march('10:00', '14:00'));
        $message = 'Only the end of a rental that left changes.';

        self::assertSame($message, Counter::invalid(static fn (): Rental => $shop->desk->reschedule($rental->id, Counter::march('11:00', '14:00'))));
        self::assertSame($message, Counter::invalid(static fn (): Rental => $shop->desk->reschedule($rental->id, $rental->interval, Selection::of('chairs', 2))));
    }

    public function testTheRulesCountFromTheBooking(): void
    {
        $shop = new Counter(new RentalShop(Counter::zone(), rules: [new MinimumNotice(60), new DurationLimits(60, 240)]));
        $shop->pieces('chairs', 4);

        $booked = $shop->desk->book(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-7');
        $shop->clock->sleep(3 * 3_600);
        $shop->counter->handOver($booked->id);

        self::assertSame(['- too_long {"minutes":240}'], Counter::refusals(static fn (): Rental => $shop->desk->reschedule($booked->id, Counter::march('12:00', '16:01'))));
        self::assertEquals(Counter::march('12:00', '16:00'), $shop->desk->reschedule($booked->id, Counter::march('12:00', '16:00'))->interval);
    }

    public function testARentalMovedFurtherAheadThanAllowedAtItsBookingIsStillExtended(): void
    {
        $shop = new Counter(new RentalShop(Counter::zone(), rules: [new MaximumAdvance(1_440), new DurationLimits(60, 240)]));
        $shop->pieces('chairs', 4);

        $booked = $shop->desk->book(Selection::of('chairs'), Counter::march('02 09:00', '02 10:00'), 'account-7');
        $shop->clock->sleep(22 * 3_600);
        $shop->desk->reschedule($booked->id, Counter::march('03 08:00', '03 10:00'));
        $shop->clock->sleep(24 * 3_600);
        $shop->counter->handOver($booked->id);

        self::assertEquals(Counter::march('03 08:00', '03 12:00'), $shop->desk->reschedule($booked->id, Counter::march('03 08:00', '03 12:00'))->interval);
        self::assertSame(['- too_long {"minutes":240}'], Counter::refusals(static fn (): Rental => $shop->desk->reschedule($booked->id, Counter::march('03 08:00', '03 12:01'))));
    }

    public function testTheHoursOfTheCounterBindOnlyARentalThatFollowedThem(): void
    {
        $shop = new Counter(new RentalShop(Counter::zone(), new WeeklyAvailability([1 => [[540, 1020]]], Counter::zone())));
        $shop->pieces('chairs', 4);
        $shop->pieces('projectors', 1);
        $shop->catalog->attach('room-1', [new Accessory('projectors')]);

        $ordinary = $shop->out('chairs', 1, Counter::march('10:00', '16:00'));
        $accessory = $shop->desk->bookAccessories('room-1', 'reservation-1', Counter::march('20:00', '23:00'), 'account-7');
        self::assertInstanceOf(Rental::class, $accessory);
        $shop->clock->sleep(10 * 3_600);
        $shop->counter->handOver($accessory->id);

        self::assertSame(['- unavailable {}'], Counter::refusals(static fn (): Rental => $shop->desk->reschedule($ordinary->id, Counter::march('10:00', '22:00'))));
        self::assertEquals(Counter::march('20:00', '02 00:00'), $shop->desk->reschedule($accessory->id, Counter::march('20:00', '02 00:00'))->interval);
    }

    public function testNothingIsAskedOfPiecesLost(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '12:00'));
        $shop->desk->book(Selection::of('chairs', 4), Counter::march('12:00', '14:00'), 'account-8');
        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs', 4, PieceCondition::Lost)]);

        self::assertTrue($shop->availability->extension($shop->rental($rental->id), Counter::march('10:00', '14:00'))->allowed());
    }
}
