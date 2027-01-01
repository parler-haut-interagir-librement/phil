<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\Event\RentalCancelled;
use Phil\EquipmentRental\Event\RentalConfirmed;
use Phil\EquipmentRental\Event\RentalHeld;
use Phil\EquipmentRental\Event\RentalRescheduled;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalAvailability;
use Phil\EquipmentRental\RentalDesk;
use Phil\EquipmentRental\RentalLine;
use Phil\EquipmentRental\RentalLock;
use Phil\EquipmentRental\RentalShop;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The accessories of a room open in the evening, its counter closed: one projector required, four microphones offered.
 */
#[CoversClass(Rental::class)]
#[CoversClass(RentalAvailability::class)]
#[CoversClass(Accessory::class)]
#[CoversClass(RentalDesk::class)]
#[CoversClass(RentalLock::class)]
final class AccessoriesTest extends TestCase
{
    private Counter $shop;

    private Interval $evening;

    private Interval $tomorrow;

    protected function setUp(): void
    {
        $this->shop = new Counter(new RentalShop(Counter::zone(), new WeeklyAvailability([1 => [[540, 1020]]], Counter::zone())));
        $this->shop->pieces('projectors', 1);
        $this->shop->pieces('microphones', 4);
        $this->shop->catalog->attach('room-1', [new Accessory('projectors'), new Accessory('microphones', 2, false)]);

        $this->evening = Counter::march('20:00', '23:00');
        $this->tomorrow = Counter::march('02 20:00', '02 23:00');
    }

    public function testThoseRequiredAreBookedWithThoseChosenWhateverTheCounterHours(): void
    {
        $required = $this->accessories();
        self::assertTrue($required->selection()->equals(Selection::of('projectors')));
        self::assertSame(['reservation-1', RentalStatus::Confirmed], [$required->reference, $required->status]);

        $chosen = $this->shop->desk->bookAccessories('room-1', 'reservation-2', $this->tomorrow, 'account-7', ['microphones']);
        self::assertTrue($chosen?->selection()->equals(new Selection([new RentalLine('projectors'), new RentalLine('microphones', 2)])));
    }

    public function testAChoiceThatIsNotOfferedIsRefused(): void
    {
        self::assertSame(
            'An equipment chosen is not among the accessories of the resource.',
            Counter::invalid(fn (): ?Rental => $this->shop->desk->bookAccessories('room-1', 'reservation-1', $this->evening, 'account-7', ['microphones', 'lamps'])),
        );
        self::assertSame([], $this->shop->rentals->ofReference('reservation-1'));
    }

    public function testAResourceWithNothingToBookGivesNothing(): void
    {
        self::assertNull($this->shop->desk->bookAccessories('room-2', 'reservation-1', $this->evening, 'account-7'));

        $this->shop->catalog->attach('room-2', [new Accessory('microphones', 2, false)]);
        self::assertNull($this->shop->desk->bookAccessories('room-2', 'reservation-1', $this->evening, 'account-7'));
        self::assertSame([], $this->shop->events->flush());
    }

    public function testTheSameRequestDeliveredAgainBooksNothingMore(): void
    {
        $rental = $this->accessories();
        self::assertEquals([new RentalConfirmed($rental->id, 'reservation-1')], $this->shop->events->flush());

        self::assertSame($rental->id, $this->accessories()->id);
        self::assertSame($rental->id, $this->accessories(true)->id);
        self::assertSame(RentalStatus::Confirmed, $this->shop->rental($rental->id)->status);
        self::assertSame([], $this->shop->events->flush());
    }

    public function testThoseHeldThenAskedForWithoutAHoldAreConfirmedOnce(): void
    {
        $held = $this->accessories(true);
        self::assertSame($held->id, $this->accessories(true)->id);
        self::assertEquals([new RentalHeld($held->id, 'reservation-1')], $this->shop->events->flush());

        $booked = $this->accessories();
        self::assertSame([$held->id, RentalStatus::Confirmed], [$booked->id, $booked->status]);
        self::assertSame(RentalStatus::Confirmed, $this->shop->rental($held->id)->status);
        self::assertSame($held->id, $this->accessories()->id);
        self::assertEquals([new RentalConfirmed($held->id, 'reservation-1')], $this->shop->events->flush());
    }

    public function testAnAccessoryTakenRefusesTheRequest(): void
    {
        $this->accessories();

        self::assertSame(
            ['projectors full {"free":0}'],
            Counter::refusals(fn (): ?Rental => $this->shop->desk->bookAccessories('room-1', 'reservation-2', $this->evening, 'account-8', ['microphones'])),
        );
        self::assertSame(4, $this->shop->availability->free('microphones', $this->evening));
    }

    public function testConfirmingTheRoomConfirmsThoseHeld(): void
    {
        $held = $this->accessories(true);
        $this->shop->events->flush();

        self::assertSame([$held->id], $this->ids($this->shop->desk->confirmFor('reservation-1')));
        self::assertEquals([new RentalConfirmed($held->id, 'reservation-1')], $this->shop->events->flush());

        self::assertSame([], $this->shop->desk->confirmFor('reservation-1'));
        self::assertSame([], $this->shop->desk->confirmFor('reservation-2'));
        self::assertSame([], $this->shop->events->flush());
    }

    public function testAHoldPastItsMomentAndTheOneThatReplacedItMakeOneRental(): void
    {
        $past = $this->accessories(true);
        $this->shop->clock->sleep(31 * 60);
        $second = $this->accessories(true);
        self::assertNotSame($past->id, $second->id);

        self::assertSame([$second->id], $this->ids($this->shop->desk->confirmFor('reservation-1')));
        self::assertSame(RentalStatus::Held, $this->shop->rental($past->id)->status);

        $this->shop->desk->expireHolds();
        self::assertSame([], $this->shop->desk->confirmFor('reservation-1'));
        self::assertSame(RentalStatus::Expired, $this->shop->rental($past->id)->status);
    }

    public function testThoseThatLeftAreNotTakenAgainByAConfirmation(): void
    {
        $past = $this->accessories(true);
        $this->shop->clock->sleep(31 * 60);
        $this->shop->counter->handOver($this->accessories()->id);
        $this->shop->desk->expireHolds();

        self::assertSame([], $this->shop->desk->confirmFor('reservation-1'));
        self::assertSame(RentalStatus::Expired, $this->shop->rental($past->id)->status);
    }

    public function testARoomExpiredThenConfirmedTakesItsAccessoriesAgain(): void
    {
        $held = $this->accessories(true);
        $this->shop->clock->sleep(31 * 60);
        $this->shop->desk->expireHolds();

        self::assertSame([$held->id], $this->ids($this->shop->desk->confirmFor('reservation-1')));
        self::assertSame(0, $this->shop->availability->free('projectors', $this->evening));
    }

    public function testARoomConfirmedTooLateSaysThatItsAccessoriesAreTaken(): void
    {
        $this->accessories(true);
        $this->shop->clock->sleep(31 * 60);
        $this->shop->desk->bookAccessories('room-1', 'reservation-2', $this->evening, 'account-8');

        self::assertSame(['projectors full {"free":0}'], Counter::refusals(fn (): array => $this->shop->desk->confirmFor('reservation-1')));
    }

    public function testMovingTheRoomMovesThem(): void
    {
        $rental = $this->accessories();
        $this->shop->events->flush();

        self::assertSame([$rental->id], $this->ids($this->shop->desk->rescheduleFor('reservation-1', $this->tomorrow)));
        self::assertEquals($this->tomorrow, $this->shop->rental($rental->id)->interval);
        self::assertEquals([new RentalRescheduled($rental->id, 'reservation-1')], $this->shop->events->flush());
    }

    public function testARoomDoesNotMoveWhereAnAccessoryIsTaken(): void
    {
        $rental = $this->accessories();
        $this->shop->desk->bookAccessories('room-1', 'reservation-2', $this->tomorrow, 'account-8');
        $this->shop->events->flush();

        self::assertSame(['projectors full {"free":0}'], Counter::refusals(fn (): array => $this->shop->desk->rescheduleFor('reservation-1', $this->tomorrow)));
        self::assertEquals($this->evening, $this->shop->rental($rental->id)->interval);
        self::assertSame([], $this->shop->events->flush());
    }

    public function testAnExpiredHoldFollowsTheRoomThenIsCheckedAtItsConfirmation(): void
    {
        foreach ([false, true] as $marked) {
            $this->setUp();
            $held = $this->accessories(true);
            $this->shop->clock->sleep(31 * 60);

            if ($marked) {
                $this->shop->desk->expireHolds();
            }

            $other = $this->shop->desk->bookAccessories('room-1', 'reservation-2', $this->tomorrow, 'account-8');
            self::assertInstanceOf(Rental::class, $other);

            self::assertSame([$held->id], $this->ids($this->shop->desk->rescheduleFor('reservation-1', $this->tomorrow)));
            self::assertSame(['projectors full {"free":0}'], Counter::refusals(fn (): array => $this->shop->desk->confirmFor('reservation-1')));

            $this->shop->desk->cancel($other->id);
            self::assertSame([$held->id], $this->ids($this->shop->desk->confirmFor('reservation-1')));
            self::assertEquals($this->tomorrow, $this->shop->rental($held->id)->interval);
        }
    }

    public function testOnlyTheHoldStillLiveFollowsTheRoom(): void
    {
        $past = $this->accessories(true);
        $this->shop->clock->sleep(31 * 60);
        $second = $this->accessories(true);

        self::assertSame([$second->id], $this->ids($this->shop->desk->rescheduleFor('reservation-1', $this->tomorrow)));
        self::assertEquals($this->evening, $this->shop->rental($past->id)->interval);
    }

    public function testARoomThatLastsTooLongIsRefused(): void
    {
        $this->accessories(true);
        $this->shop->clock->sleep(31 * 60);

        self::assertSame('A rental lasts 366 days at most.', Counter::invalid(fn (): array => $this->shop->desk->rescheduleFor('reservation-1', Counter::span('2027-03-02 00:00', '2028-03-03 00:00'))));
    }

    public function testCancellingTheRoomCancelsThem(): void
    {
        $rental = $this->accessories();
        $held = $this->shop->desk->bookAccessories('room-1', 'reservation-1', $this->tomorrow, 'account-7', hold: true);
        self::assertInstanceOf(Rental::class, $held);
        $this->shop->events->flush();

        self::assertEqualsCanonicalizing([$rental->id, $held->id], $this->ids($this->shop->desk->cancelFor('reservation-1')));
        self::assertSame(1, $this->shop->availability->free('projectors', $this->evening));
        self::assertEqualsCanonicalizing([new RentalCancelled($rental->id, 'reservation-1'), new RentalCancelled($held->id, 'reservation-1')], $this->shop->events->flush());
        self::assertSame([], $this->shop->desk->cancelFor('reservation-1'));
    }

    public function testThoseAlreadyHandedOverAreNeitherMovedNorCancelled(): void
    {
        $rental = $this->accessories();
        $this->shop->counter->handOver($rental->id);

        self::assertSame([], $this->shop->desk->rescheduleFor('reservation-1', $this->tomorrow));
        self::assertSame([], $this->shop->desk->cancelFor('reservation-1'));
        self::assertSame([], $this->shop->desk->confirmFor('reservation-1'));
        self::assertSame(RentalStatus::Out, $this->shop->rental($rental->id)->status);
        self::assertEquals($this->evening, $this->shop->rental($rental->id)->interval);
    }

    public function testThoseHandedOverInTheMeantimeAreLeftOut(): void
    {
        $rental = $this->accessories();
        $this->shop->rentals->before = fn (): Rental => $this->shop->counter->handOver($rental->id);
        self::assertSame([], $this->shop->desk->cancelFor('reservation-1'));
        self::assertSame(RentalStatus::Out, $this->shop->rental($rental->id)->status);

        $this->setUp();
        $rental = $this->accessories();
        $this->shop->rentals->before = fn (): Rental => $this->shop->counter->handOver($rental->id);
        self::assertSame([], $this->shop->desk->rescheduleFor('reservation-1', $this->tomorrow));
        self::assertEquals($this->evening, $this->shop->rental($rental->id)->interval);
    }

    public function testAConfirmationDeliveredTwiceAtOnceConfirmsOnce(): void
    {
        $held = $this->accessories(true);
        $this->shop->events->flush();
        $this->shop->rentals->before = fn (): array => $this->shop->desk->confirmFor('reservation-1');

        self::assertSame([], $this->shop->desk->confirmFor('reservation-1'));
        self::assertEquals([new RentalConfirmed($held->id, 'reservation-1')], $this->shop->events->flush());
    }

    private function accessories(bool $hold = false): Rental
    {
        $rental = $this->shop->desk->bookAccessories('room-1', 'reservation-1', $this->evening, 'account-7', hold: $hold);
        self::assertInstanceOf(Rental::class, $rental);

        return $rental;
    }

    /**
     * @param list<Rental> $rentals
     *
     * @return list<string>
     */
    private function ids(array $rentals): array
    {
        return array_map(static fn (Rental $rental): string => $rental->id, $rentals);
    }
}
