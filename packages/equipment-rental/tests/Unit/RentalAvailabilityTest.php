<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\DayCount;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\EquipmentDay;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\EquipmentRental\Kit;
use Phil\EquipmentRental\Occupation;
use Phil\EquipmentRental\PieceCondition;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Reservation\Interval;
use Phil\Reservation\Rule\DurationLimits;
use Phil\Stockroom\ItemCondition;
use Phil\Stockroom\Place;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Rental::class)]
#[CoversClass(RentalShop::class)]
#[CoversClass(Kit::class)]
#[CoversClass(EquipmentDay::class)]
#[CoversClass(Occupation::class)]
#[CoversClass(RentalAvailability::class)]
final class RentalAvailabilityTest extends TestCase
{
    public function testThePiecesOfferedAreThoseHereAndThoseOutWithARental(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 20);

        $later = Counter::march('08 10:00', '08 12:00');
        self::assertSame(20, $shop->availability->free('chairs', $later));

        $shop->stockroom->issue('chairs', Place::event('party'), 5);
        $shop->stockroom->issue('chairs', Place::holder('someone-else'), 3);
        self::assertSame(12, $shop->availability->free('chairs', $later));

        $shop->out('chairs', 4, Counter::march('10:00', '12:00'));
        self::assertSame(12, $shop->availability->free('chairs', $later));
        self::assertSame(8, $shop->availability->free('chairs', Counter::march('10:00', '12:00')));

        $shop->catalog->setAside('chairs', 2);
        self::assertSame(10, $shop->availability->free('chairs', $later));
    }

    public function testAnItemUnderRepairRetiredOrUnknownIsNotOffered(): void
    {
        $shop = new Counter();
        $shop->units('projectors', ['p-1', 'p-2', 'p-3']);
        $shop->equipments->save(new Equipment('projectors', 'Projector', ['p-1', 'p-2', 'p-3', 'gone']));

        $span = Counter::march('12:00', '14:00');
        self::assertSame(3, $shop->availability->free('projectors', $span));

        $shop->stockroom->setCondition('p-1', ItemCondition::NeedsRepair);
        $shop->stockroom->setCondition('p-2', ItemCondition::Retired);
        self::assertSame(1, $shop->availability->free('projectors', $span));
    }

    public function testNothingOfferedIsRefusedWithAMaximumOfZero(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 2);
        $shop->catalog->setAside('chairs', 5);

        $span = Counter::march('12:00', '14:00');

        self::assertSame(['chairs quantity {"max":0}'], Counter::reasons($shop->availability->check(Selection::of('chairs'), $span)));
        self::assertSame(0, $shop->availability->free('chairs', $span));
        self::assertNull($shop->availability->next(Selection::of('chairs'), $span));
    }

    public function testEveryReasonIsGivenForEveryEquipment(): void
    {
        $shop = new Counter(new RentalShop(Counter::zone(), rules: [new DurationLimits(180)]));
        $shop->pieces('chairs', 4);
        $shop->pieces('tables', 2);
        $shop->pieces('lamps', 9);

        $other = $shop->desk->book(Selection::of('chairs', 3), Counter::march('12:00', '16:00'), 'account-1');

        $decision = $shop->availability->check(new Selection([new RentalLine('chairs', 2), new RentalLine('tables', 3), new RentalLine('lamps')]), Counter::march('09:00', '13:00'));
        self::assertSame(['- too_soon {"minutes":0}', 'chairs full {"free":1}', 'tables quantity {"max":2}'], Counter::reasons($decision));
        self::assertSame([$other->id], $decision->of('chairs')[0]->conflicts);

        $short = Counter::march('17:00', '18:00');
        self::assertSame(['- too_short {"minutes":180}'], Counter::reasons($shop->availability->follows($short)));
        self::assertTrue($shop->availability->check(Selection::of('chairs'), $short, rules: false)->allowed());
    }

    public function testARentalBeingMovedIsNotCounted(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->desk->book(Selection::of('chairs', 3), Counter::march('12:00', '14:00'), 'account-1');
        $span = Counter::march('13:00', '15:00');

        self::assertSame(1, $shop->availability->free('chairs', $span));
        self::assertSame(4, $shop->availability->free('chairs', $span, $rental->id));
        self::assertTrue($shop->availability->check(Selection::of('chairs', 4), $span, $rental->id)->allowed());
    }

    public function testTheTurnaroundOfAWeekendHoldsToTheMinute(): void
    {
        $shop = new Counter();
        $shop->pieces('sound', 1, preparation: 30, turnaround: 2_880);

        $weekend = Counter::march('05 18:00', '06 12:00');
        $shop->desk->book(Selection::of('sound'), $weekend, 'account-1');

        // Two days after Saturday noon, then half an hour to prepare the next one.
        self::assertSame(['sound full {"free":0}'], Counter::reasons($shop->availability->check(Selection::of('sound'), Counter::march('08 12:29', '08 15:00'))));
        self::assertTrue($shop->availability->check(Selection::of('sound'), Counter::march('08 12:30', '08 15:00'))->allowed());
        self::assertSame(2, new RentalShop(Counter::zone())->billedDays($weekend));
    }

    public function testIdentifiersMadeOfDigitsAreFollowedThrough(): void
    {
        $shop = new Counter();
        $shop->units('7', ['1042', '1043']);
        $shop->rentals->save(Counter::written(Counter::march('12:00', '14:00'), lines: [new RentedLine('7', 1)], id: '12'));
        $shop->counter->handOver('12');

        self::assertSame(1, $shop->availability->free('7', Counter::march('12:00', '14:00')));
        self::assertSame(2, $shop->availability->free('7', Counter::march('15:00', '16:00')));
        self::assertSame(['12'], $shop->availability->check(Selection::of('7', 2), Counter::march('12:00', '14:00'))->refusals[0]->conflicts);
    }

    public function testTheScarcestPartLimitsAKit(): void
    {
        $shop = new Counter();
        $shop->pieces('speakers', 6);
        $shop->pieces('cables', 11);

        $kit = new Kit('sound', 'Sound', [new RentalLine('speakers', 2), new RentalLine('cables', 4)]);
        $span = Counter::march('12:00', '14:00');

        self::assertSame(2, $shop->availability->freeKits($kit, $span));

        $shop->desk->book(Selection::of('speakers', 3), $span, 'account-1');
        self::assertSame(1, $shop->availability->freeKits($kit, $span));
    }

    public function testAnUnknownEquipmentIsRefused(): void
    {
        $this->expectExceptionObject(UnknownRental::equipment());
        new Counter()->availability->check(Selection::of('nothing'), Counter::march('12:00', '14:00'));
    }

    public function testThePreparationAndTheTurnaroundAreToldFromTheRental(): void
    {
        $shop = new Counter();
        $shop->pieces('sound', 4, 30, 60);

        $second = $shop->desk->book(Selection::of('sound'), Counter::march('15:00', '16:00'), 'account-1');
        $first = $shop->desk->book(Selection::of('sound', 2), Counter::march('12:00', '14:00'), 'account-1');
        $names = [$first->id => 'first', $second->id => 'second'];
        $written = static fn (Occupation $occupation): string => \sprintf('%s %s %s-%s %d', $names[$occupation->rental] ?? '?', $occupation->kind->value, $occupation->interval->start->format('H:i'), $occupation->interval->end->format('H:i'), $occupation->quantity);

        self::assertSame([
            'first preparation 11:30-12:00 2',
            'first rented 12:00-14:00 2',
            'first turnaround 14:00-15:00 2',
            'second preparation 14:30-15:00 1',
            'second rented 15:00-16:00 1',
            'second turnaround 16:00-17:00 1',
        ], array_map($written, $shop->availability->occupations('sound', Counter::march('11:00', '18:00'))));
        self::assertSame(['first turnaround 14:00-15:00 2'], array_map($written, $shop->availability->occupations('sound', Counter::march('14:00', '14:30'))));
    }

    public function testAnEquipmentWithoutBuffersHasNoEmptyOccupation(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->desk->book(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-1');

        self::assertCount(1, $shop->availability->occupations('chairs', Counter::march('10:00', '18:00')));
    }

    public function testTheCalendarGivesTheHighestOfEachDay(): void
    {
        $shop = new Counter();
        $shop->pieces('sound', 5, turnaround: 60);
        $shop->desk->book(Selection::of('sound', 2), Counter::march('02 10:00', '03 23:30'), 'account-1');
        $shop->desk->book(Selection::of('sound', 1), Counter::march('02 08:00', '02 09:00'), 'account-1');

        self::assertEquals([
            new EquipmentDay('2027-03-01', 0, 0, 5, 0),
            new EquipmentDay('2027-03-02', 2, 1, 3, 0),
            new EquipmentDay('2027-03-03', 2, 2, 3, 0),
            new EquipmentDay('2027-03-04', 0, 2, 3, 0),
            new EquipmentDay('2027-03-05', 0, 0, 5, 0),
        ], $shop->availability->days('sound', Counter::march('01 12:00', '05 12:00')));
    }

    public function testTheCalendarShowsThePiecesPromisedBeyondWhatIsLeft(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 3);
        $shop->desk->book(Selection::of('chairs', 3), Counter::march('02 10:00', '02 12:00'), 'account-1');
        $shop->stockroom->lose('chairs', Place::container('shelf'), 2);

        self::assertEquals([new EquipmentDay('2027-03-02', 3, 0, 0, 2)], $shop->availability->days('chairs', Counter::march('02 08:00', '02 09:00')));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function longAndShortDays(): iterable
    {
        yield 'a day of 23 hours' => ['America/Toronto', '2027-03-14', '2027-03-15'];
        yield 'a day of 25 hours' => ['America/Toronto', '2027-11-07', '2027-11-08'];
        yield 'a next day that starts at 1:00' => ['America/Sao_Paulo', '2018-11-03', '2018-11-04'];
    }

    /**
     * A rental that fills the last second of a day, and another the first of the next one.
     */
    #[DataProvider('longAndShortDays')]
    public function testADayRunsFromItsFirstSecondToThatOfTheNext(string $zone, string $day, string $next): void
    {
        $timezone = new DateTimeZone($zone);
        $shop = new Counter(new RentalShop($timezone, dayCount: DayCount::TwentyFourHours));
        $shop->pieces('chairs', 9);

        $midnight = new DateTimeImmutable($next.' 00:00:00', $timezone)->getTimestamp();
        $shop->rentals->save(Counter::written(Interval::ofTimestamps($midnight - 1, $midnight, $timezone), id: 'last'));
        $shop->rentals->save(Counter::written(Interval::ofTimestamps($midnight, $midnight + 1, $timezone), lines: [new RentedLine('chairs', 5)], id: 'first'));

        $noon = static fn (string $date): DateTimeImmutable => new DateTimeImmutable($date.' 12:00:00', $timezone);

        self::assertEquals(
            [new EquipmentDay($day, 2, 0, 7, 0), new EquipmentDay($next, 5, 0, 4, 0)],
            $shop->availability->days('chairs', new Interval($noon($day), $noon($next))),
        );
        self::assertEquals([new EquipmentDay($day, 2, 0, 7, 0)], $shop->availability->days('chairs', new Interval($noon($day), $noon($day)->setTime(13, 0))));
    }

    public function testTheCalendarReads366Days(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);

        self::assertCount(366, $shop->availability->days('chairs', Counter::span('2027-01-01 00:00', '2028-01-02 00:00')));
        self::assertSame('A rental lasts 366 days at most.', Counter::invalid(static fn (): array => $shop->availability->days('chairs', Counter::span('2027-01-01 00:00', '2028-01-02 00:01'))));
    }

    public function testAnEarlyReturnFreesThePiecesAfterTheirTurnaround(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4, turnaround: 60);

        $rental = $shop->out('chairs', 4, Counter::march('10:00', '18:00'));
        $shop->clock->sleep(3_600);
        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs', 4)]);

        self::assertSame(0, $shop->availability->free('chairs', Counter::march('11:59', '13:00')));
        self::assertSame(4, $shop->availability->free('chairs', Counter::march('12:00', '13:00')));
    }

    public function testALateRentalHoldsItsPiecesOnlyUntilNow(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->out('chairs', 4, Counter::march('10:00', '11:00'));
        $shop->clock->sleep(7_200);

        self::assertSame(['chairs full {"free":0}'], Counter::reasons($shop->availability->check(Selection::of('chairs'), Counter::march('12:00', '13:00'))));
        self::assertTrue($shop->availability->check(Selection::of('chairs', 4), Counter::march('12:01', '13:00'))->allowed());
    }

    public function testPiecesLostOrDamagedAreOfferedNoMore(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 6);

        $rental = $shop->out('chairs', 3, Counter::march('10:00', '11:00'));
        $shop->counter->takeBack($rental->id, [new CountedPiece('chairs', 1), new CountedPiece('chairs', 1, PieceCondition::Damaged), new CountedPiece('chairs', 1, PieceCondition::Lost)]);

        self::assertSame(4, $shop->availability->free('chairs', Counter::march('12:00', '13:00')));
    }

    public function testAHoldPastItsMomentFreesItsPiecesBeforeItIsMarked(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->desk->hold(Selection::of('chairs', 4), Counter::march('12:00', '14:00'), 'account-1');
        $shop->clock->sleep(1_799);
        self::assertSame(0, $shop->availability->free('chairs', $rental->interval));

        $shop->clock->sleep(1);
        self::assertSame(4, $shop->availability->free('chairs', $rental->interval));
        self::assertSame(RentalStatus::Held, $shop->rental($rental->id)->status);
    }
}
