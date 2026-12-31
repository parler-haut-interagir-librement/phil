<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Closure;
use DateInterval;
use Phil\EquipmentRental\CountedPiece;
use Phil\EquipmentRental\Equipment;
use Phil\EquipmentRental\Event\RentalCancelled;
use Phil\EquipmentRental\Event\RentalConfirmed;
use Phil\EquipmentRental\Event\RentalExpired;
use Phil\EquipmentRental\Event\RentalHeld;
use Phil\EquipmentRental\Event\RentalRescheduled;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\Exception\UnknownRental;
use Phil\EquipmentRental\LateFee;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalLock;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\RentedLine;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Reservation\Rule\MinimumNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Selection::class)]
#[CoversClass(RentalShop::class)]
#[CoversClass(Rental::class)]
#[CoversClass(RentalAvailability::class)]
#[CoversClass(RentalCancelled::class)]
#[CoversClass(RentalConfirmed::class)]
#[CoversClass(RentalDesk::class)]
#[CoversClass(RentalExpired::class)]
#[CoversClass(RentalHeld::class)]
#[CoversClass(RentalLock::class)]
#[CoversClass(RentalRescheduled::class)]
final class RentalDeskTest extends TestCase
{
    public function testAHoldIsKeptForTheShopsTimeThenConfirmed(): void
    {
        $shop = new Counter(new RentalShop(Counter::zone(), holdMinutes: 45));
        $shop->pieces('chairs', 4, deposit: Counter::cad(500));

        $held = $shop->desk->hold(Selection::of('chairs', 2), Counter::march('12:00', '14:00'), 'account-7', 'order-42');

        self::assertSame([RentalStatus::Held, 'account-7', 'order-42'], [$held->status, $held->holder, $held->reference]);
        self::assertEquals(Counter::at('2027-03-01 10:45'), $held->holdExpiresAt);
        self::assertEquals([new RentedLine('chairs', 2, Counter::cad(500))], $held->lines);
        self::assertSame($held, $shop->rental($held->id));
        self::assertEquals([new RentalHeld($held->id, 'order-42')], $shop->events->flush());

        self::assertSame(RentalStatus::Confirmed, $shop->desk->confirm($held->id)->status);
        self::assertSame(RentalStatus::Confirmed, $shop->rental($held->id)->status);
        self::assertEquals([new RentalConfirmed($held->id, 'order-42')], $shop->events->flush());
    }

    public function testABookingIsConfirmedAtOnce(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->desk->book(Selection::of('chairs', 4), Counter::march('12:00', '14:00'), 'account-7');

        self::assertSame(RentalStatus::Confirmed, $rental->status);
        self::assertNull($rental->holdExpiresAt);
        self::assertEquals([new RentalConfirmed($rental->id)], $shop->events->flush());
        self::assertSame(['chairs full {"free":0}'], Counter::refusals(static fn (): Rental => $shop->desk->book(Selection::of('chairs'), Counter::march('13:59', '15:00'), 'account-8')));
        self::assertSame([], $shop->events->flush());
    }

    public function testEveryEquipmentIsBookedOrNone(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->pieces('tables', 1);

        $selection = new Selection([new RentalLine('tables', 2), new RentalLine('chairs')]);

        self::assertSame(['tables quantity {"max":1}'], Counter::refusals(static fn (): Rental => $shop->desk->book($selection, Counter::march('12:00', '14:00'), 'account-7')));
        self::assertSame(4, $shop->availability->free('chairs', Counter::march('12:00', '14:00')));
        self::assertSame(['chairs', 'tables'], $shop->rentals->locks[\count($shop->rentals->locks) - 1]);
    }

    public function testTheTermsAreThoseOfTheDayOfTheBooking(): void
    {
        $shop = new Counter();
        $fee = new LateFee(Counter::cad(100));
        $shop->pieces('chairs', 4, deposit: Counter::cad(500), lateFee: $fee);
        $rental = $shop->desk->book(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-7');
        $shop->catalog->save(new Equipment('chairs', 'Chair', ['chairs'], deposit: Counter::cad(900)));

        self::assertEquals(new RentedLine('chairs', 1, Counter::cad(500), $fee), $shop->desk->reschedule($rental->id, Counter::march('13:00', '15:00'))->lines[0]);
        self::assertEquals(
            new RentedLine('chairs', 2, Counter::cad(900)),
            $shop->desk->reschedule($rental->id, Counter::march('13:00', '15:00'), Selection::of('chairs', 2))->lines[0],
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function walkIns(): iterable
    {
        yield '299 seconds ago' => ['2027-03-01 09:55:01', true];
        yield '300 seconds ago' => ['2027-03-01 09:55:00', true];
        yield '301 seconds ago' => ['2027-03-01 09:54:59', false];
    }

    #[DataProvider('walkIns')]
    public function testARentalMadeAtTheCounterMayHaveJustStarted(string $start, bool $accepted): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $book = static fn (): Rental => $shop->desk->book(Selection::of('chairs'), Counter::span($start, '2027-03-01 14:00'), 'account-7');

        if (!$accepted) {
            self::assertSame(['- too_soon {"minutes":0}'], Counter::refusals($book));

            return;
        }

        self::assertEquals(Counter::at($start), $book()->interval->start);
    }

    public function testThatMomentIsNoWayAroundTheNoticeOfTheShop(): void
    {
        $shop = new Counter(new RentalShop(Counter::zone(), rules: [new MinimumNotice(60)]));
        $shop->pieces('chairs', 4);

        self::assertSame(['- too_soon {"minutes":60}'], Counter::refusals(static fn (): Rental => $shop->desk->book(Selection::of('chairs'), Counter::march('09:58', '14:00'), 'account-7')));
    }

    public function testASpanAlreadyOverIsRefused(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $message = 'The span of the rental is over.';

        self::assertSame($message, Counter::invalid(static fn (): Rental => $shop->desk->book(Selection::of('chairs'), Counter::march('09:56', '10:00'), 'account-7')));

        $held = $shop->desk->hold(Selection::of('chairs'), Counter::march('10:00', '10:10'), 'account-7');
        self::assertSame($message, Counter::invalid(static fn (): Rental => $shop->desk->reschedule($held->id, Counter::march('09:58', '10:00'))));
        $shop->clock->sleep(600);
        self::assertSame($message, Counter::invalid(static fn (): Rental => $shop->desk->confirm($held->id)));
        self::assertSame(RentalStatus::Held, $shop->rental($held->id)->status);
    }

    public function testAnExpiredHoldIsConfirmedWhileItsPiecesAreFree(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $span = Counter::march('12:00', '14:00');
        $marked = $shop->desk->hold(Selection::of('chairs', 2), $span, 'account-7');
        $past = $shop->desk->hold(Selection::of('chairs', 2), $span, 'account-7');
        $shop->clock->sleep(1_800);
        $shop->desk->expireHolds(1);

        self::assertSame(RentalStatus::Confirmed, $shop->desk->confirm($marked->id)->status);
        self::assertSame(RentalStatus::Confirmed, $shop->desk->confirm($past->id)->status);
        self::assertSame(0, $shop->availability->free('chairs', $span));
    }

    public function testAnExpiredHoldWhosePiecesWereTakenIsRefused(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $span = Counter::march('12:00', '14:00');
        $held = $shop->desk->hold(Selection::of('chairs', 2), $span, 'account-7');
        $shop->clock->sleep(1_800);
        $shop->desk->book(Selection::of('chairs', 3), $span, 'account-8');
        $shop->events->flush();

        self::assertSame(['chairs full {"free":1}'], Counter::refusals(static fn (): Rental => $shop->desk->confirm($held->id)));
        self::assertSame(RentalStatus::Held, $shop->rental($held->id)->status);
        self::assertSame([], $shop->events->flush());
    }

    public function testExpiredHoldsAreMarkedTheOldestFirstUpToALimit(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 9);

        $span = Counter::march('12:00', '14:00');
        $first = $shop->desk->hold(Selection::of('chairs'), $span, 'account-7', 'order-1');
        $shop->clock->sleep(60);
        $second = $shop->desk->hold(Selection::of('chairs'), $span, 'account-7');
        $confirmed = $shop->desk->book(Selection::of('chairs'), $span, 'account-7');
        $shop->clock->sleep(1_740);
        $shop->events->flush();

        self::assertSame(1, $shop->desk->expireHolds());
        self::assertEquals([new RentalExpired($first->id, 'order-1')], $shop->events->flush());

        $shop->clock->sleep(3_600);
        self::assertSame(0, $shop->desk->expireHolds(0));
        self::assertSame(1, $shop->desk->expireHolds(1));
        self::assertSame(0, $shop->desk->expireHolds());
        self::assertSame([RentalStatus::Expired, RentalStatus::Confirmed], [$shop->rental($second->id)->status, $shop->rental($confirmed->id)->status]);
    }

    public function testTwoWorkersAnnounceEachExpiryOnce(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 9);

        $holds = [
            $shop->desk->hold(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-7'),
            $shop->desk->hold(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-7'),
        ];
        $shop->clock->sleep(1_800);
        $shop->events->flush();

        $other = null;
        $shop->rentals->before = static function () use ($shop, &$other): void {
            $other = $shop->desk->expireHolds();
        };

        self::assertSame(0, $shop->desk->expireHolds());
        self::assertSame(2, $other);
        self::assertEqualsCanonicalizing(
            array_map(static fn (Rental $hold): RentalExpired => new RentalExpired($hold->id), $holds),
            $shop->events->flush(),
        );
    }

    public function testAHoldConfirmedInTheMeantimeDoesNotExpire(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 9);

        $held = $shop->desk->hold(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-7');
        $shop->clock->sleep(1_800);
        $shop->rentals->before = static fn (): Rental => $shop->desk->confirm($held->id);

        self::assertSame(0, $shop->desk->expireHolds());
        self::assertSame(RentalStatus::Confirmed, $shop->rental($held->id)->status);
    }

    public function testARentalMovesOverItsFormerSpan(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $rental = $shop->desk->book(Selection::of('chairs', 4), Counter::march('12:00', '14:00'), 'account-7', 'order-42');
        $shop->events->flush();

        self::assertEquals(Counter::march('13:00', '15:00'), $shop->desk->reschedule($rental->id, Counter::march('13:00', '15:00'))->interval);
        self::assertEquals([new RentalRescheduled($rental->id, 'order-42')], $shop->events->flush());

        $shop->desk->book(Selection::of('chairs'), Counter::march('15:00', '16:00'), 'account-8');
        $shop->events->flush();
        self::assertSame(['chairs full {"free":3}'], Counter::refusals(static fn (): Rental => $shop->desk->reschedule($rental->id, Counter::march('14:00', '15:01'))));
        self::assertEquals(Counter::march('13:00', '15:00'), $shop->rental($rental->id)->interval);
        self::assertSame([], $shop->events->flush());
    }

    public function testChangingEquipmentsLocksTheOldAndTheNew(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->pieces('armchairs', 4);

        $span = Counter::march('12:00', '14:00');
        $rental = $shop->desk->book(Selection::of('chairs', 4), $span, 'account-7');

        self::assertEquals([new RentedLine('armchairs', 3)], $shop->desk->reschedule($rental->id, $span, Selection::of('armchairs', 3))->lines);
        self::assertSame(['armchairs', 'chairs'], $shop->rentals->locks[\count($shop->rentals->locks) - 1]);
        self::assertSame([4, 1], [$shop->availability->free('chairs', $span), $shop->availability->free('armchairs', $span)]);
    }

    public function testEquipmentsDoNotChangeWhileADepositIsHeldForThem(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4, deposit: Counter::cad(500));

        $span = Counter::march('12:00', '14:00');
        $rental = $shop->desk->book(Selection::of('chairs'), $span, 'account-7');
        $shop->deposits->hold($rental->id);

        self::assertSame(
            'A deposit is held for these equipments: release it before changing them.',
            Counter::invalid(static fn (): Rental => $shop->desk->reschedule($rental->id, $span, Selection::of('chairs', 2))),
        );
        $shop->deposits->release($rental->id);
        self::assertSame(2, $shop->desk->reschedule($rental->id, $span, Selection::of('chairs', 2))->lines[0]->quantity);
    }

    public function testAnExpiredHoldMovesAndStaysExpired(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $held = $shop->desk->hold(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-7');
        $shop->clock->sleep(1_800);
        $shop->desk->expireHolds();

        $moved = $shop->desk->reschedule($held->id, Counter::march('15:00', '16:00'));
        self::assertSame(RentalStatus::Expired, $moved->status);
        self::assertSame(4, $shop->availability->free('chairs', Counter::march('15:00', '16:00')));
        self::assertEquals(Counter::march('15:00', '16:00'), $shop->desk->confirm($held->id)->interval);

        $shop->desk->cancel($held->id);
        self::assertSame('A rental cancelled is not moved.', Counter::invalid(static fn (): Rental => $shop->desk->reschedule($held->id, Counter::march('17:00', '18:00'))));
    }

    public function testACancellationFreesThePieces(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $span = Counter::march('12:00', '14:00');
        $rental = $shop->desk->book(Selection::of('chairs', 4), $span, 'account-7', 'order-42');
        $shop->events->flush();
        $shop->desk->cancel($rental->id);

        self::assertSame(RentalStatus::Cancelled, $shop->rental($rental->id)->status);
        self::assertSame(4, $shop->availability->free('chairs', $span));
        self::assertEquals([new RentalCancelled($rental->id, 'order-42')], $shop->events->flush());
        self::assertSame('A rental cancelled is not cancelled.', Counter::invalid(static fn (): Rental => $shop->desk->cancel($rental->id)));
    }

    public function testEquipmentsChangedByAnotherRequestAreNotTouchedWithoutTheirLock(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);
        $shop->pieces('tables', 4);

        $span = Counter::march('12:00', '14:00');
        $rental = $shop->desk->book(Selection::of('chairs'), $span, 'account-7');
        $shop->rentals->before = static fn (): Rental => $shop->desk->reschedule($rental->id, $span, Selection::of('tables'));

        self::assertSame('The rental changed in the meantime: try again.', Counter::invalid(static fn (): Rental => $shop->desk->cancel($rental->id)));
        self::assertSame(RentalStatus::Confirmed, $shop->rental($rental->id)->status);
    }

    public function testWithoutADispatcherNothingIsAnnounced(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $desk = new RentalDesk(new RentalShop(Counter::zone()), $shop->equipments, $shop->accessories, $shop->rentals, $shop->availability, $shop->clock);
        $desk->confirm($desk->hold(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-7')->id);

        self::assertSame([], $shop->events->flush());
    }

    public function testAPersonIsNeverNamedByAnEMailAddress(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 4);

        $span = Counter::march('12:00', '14:00');

        self::assertStringStartsWith('The holder of a rental is', Counter::invalid(static fn (): Rental => $shop->desk->book(Selection::of('chairs'), $span, 'someone@example.org')));
        self::assertSame(4, $shop->availability->free('chairs', $span));
    }

    /**
     * @return iterable<string, array{Closure(RentalDesk): mixed, UnknownRental}>
     */
    public static function unknown(): iterable
    {
        $span = Counter::march('12:00', '14:00');

        yield 'an equipment booked' => [static fn (RentalDesk $desk): mixed => $desk->book(Selection::of('nothing'), $span, 'account-7'), UnknownRental::equipment()];
        yield 'a rental confirmed' => [static fn (RentalDesk $desk): mixed => $desk->confirm('nothing'), UnknownRental::rental()];
        yield 'a rental moved' => [static fn (RentalDesk $desk): mixed => $desk->reschedule('nothing', $span), UnknownRental::rental()];
        yield 'a rental cancelled' => [static fn (RentalDesk $desk): mixed => $desk->cancel('nothing'), UnknownRental::rental()];
    }

    /**
     * @param Closure(RentalDesk): mixed $request
     */
    #[DataProvider('unknown')]
    public function testWhatDoesNotExistIsRefused(Closure $request, UnknownRental $unknown): void
    {
        $this->expectExceptionObject($unknown);
        $request(new Counter()->desk);
    }

    public function testOldRentalsAreForgottenOnceSettled(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 9, deposit: Counter::cad(500), lateFee: new LateFee(Counter::cad(100)));

        $span = Counter::march('12:00', '14:00');
        $book = static fn (): string => $shop->desk->book(Selection::of('chairs'), $span, 'account-7')->id;
        [$cancelled, $withDeposit, $late, $live] = [$book(), $book(), $book(), $book()];
        $shop->desk->cancel($cancelled);
        $shop->deposits->hold($withDeposit);
        $shop->desk->cancel($withDeposit);
        $shop->deposits->record($late, 'cash-1');
        $shop->counter->handOver($late);
        $shop->clock->sleep(5 * 3_600);
        $shop->counter->takeBack($late, [new CountedPiece('chairs')]);
        $shop->clock->sleep(31 * 86_400);

        $before = $shop->clock->now()->sub(new DateInterval('PT43200M'));

        self::assertSame([$cancelled], array_map(static fn (Rental $rental): string => $rental->id, $shop->desk->forget($before)));
        self::assertNull($shop->rentals->get($cancelled));

        $shop->deposits->release($withDeposit);
        $shop->deposits->settle($late);
        self::assertSame([$withDeposit], array_map(static fn (Rental $rental): string => $rental->id, $shop->desk->forget($before, 1)));
        self::assertSame([$late], array_map(static fn (Rental $rental): string => $rental->id, $shop->desk->forget($before)));
        self::assertSame(RentalStatus::Confirmed, $shop->rental($live)->status);
    }

    public function testARentalIsKeptFor30Days(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 9);

        $rental = $shop->desk->book(Selection::of('chairs'), Counter::march('12:00', '14:00'), 'account-7');
        $shop->desk->cancel($rental->id);
        $shop->clock->sleep(30 * 86_400);

        $closed = Counter::at(Counter::NOW);

        // Closed at that very moment, not before it.
        self::assertSame([], $shop->desk->forget($closed));
        self::assertSame('A rental is kept for at least 30 days after it is closed.', Counter::invalid(static fn (): array => $shop->desk->forget($closed->add(new DateInterval('PT1S')))));

        $shop->clock->sleep(1);
        self::assertCount(1, $shop->desk->forget($closed->add(new DateInterval('PT1S'))));
    }

    public function testARefusalIsAnExceptionOfTheLibrary(): void
    {
        $shop = new Counter();
        $shop->pieces('chairs', 1);

        $this->expectException(RentalRefused::class);
        $this->expectExceptionMessageIsOrContains('The rental is refused: its decision gives the reasons.');
        $shop->desk->hold(Selection::of('chairs', 2), Counter::march('12:00', '14:00'), 'account-7');
    }
}
