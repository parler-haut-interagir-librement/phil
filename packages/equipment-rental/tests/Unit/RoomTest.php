<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Tests\Unit;

use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\Exception\RentalRefused;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRental\Tests\Unit\Fixture\Counter;
use Phil\EquipmentRental\Tests\Unit\Fixture\InMemoryReservations;
use Phil\EquipmentRental\Tests\Unit\Fixture\InMemoryResources;
use Phil\Reservation\Exception\ReservationException;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Event\ReservationCancelled;
use Phil\ReservationBundle\Domain\Event\ReservationConfirmed;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The room of the documentation: the real `Reservations` of phil/reservation-bundle over arrays, and the two listeners
 * that make the accessories follow it.
 */
#[CoversNothing]
final class RoomTest extends TestCase
{
    private Counter $shop;

    private Reservations $reservations;

    private BookableResource $room;

    protected function setUp(): void
    {
        $this->shop = new Counter();
        $this->shop->pieces('projectors', 1);
        $this->shop->pieces('microphones', 4);

        $resources = new InMemoryResources();
        $this->room = BookableResource::create('Room', timezone: 'America/Toronto');
        $resources->save($this->room);
        $this->shop->catalog->attach($this->room->id, [new Accessory('projectors'), new Accessory('microphones', 2, false)]);
        $this->reservations = new Reservations($resources, new InMemoryReservations(), $this->shop->clock, $this->shop->events);
        $this->shop->events->listeners = [
            ReservationConfirmed::class => function (object $event): void {
                self::assertInstanceOf(ReservationConfirmed::class, $event);
                $this->shop->desk->confirmFor($event->reservationId);
            },
            ReservationCancelled::class => function (object $event): void {
                self::assertInstanceOf(ReservationCancelled::class, $event);
                $this->shop->desk->cancelFor($event->reservationId);
            },
        ];
    }

    public function testTheAccessoriesAreConfirmedThenCancelledWithTheRoom(): void
    {
        $reservation = $this->hold(Counter::march('18:00', '22:00'));
        self::assertSame(RentalStatus::Held, $this->accessories($reservation)->status);

        $this->reservations->confirm($reservation->id);
        self::assertSame(RentalStatus::Confirmed, $this->accessories($reservation)->status);

        $this->reservations->cancel($reservation->id);
        self::assertSame(RentalStatus::Cancelled, $this->accessories($reservation)->status);
        self::assertSame([1, 4], [$this->free('projectors'), $this->free('microphones')]);
    }

    public function testARoomWhoseAccessoryIsTakenIsGivenBack(): void
    {
        $this->shop->desk->book(Selection::of('projectors'), Counter::march('17:00', '19:00'), 'account-8');

        try {
            $this->hold(Counter::march('18:00', '22:00'));
            self::fail('The room was kept without its projector.');
        } catch (RentalRefused) {
            self::assertTrue($this->reservations->check($this->room->id, Counter::at('2027-03-01 18:00'), Counter::at('2027-03-01 22:00'))->allowed());
        }
    }

    public function testARoomExpiredThenConfirmedTakesItsAccessoriesAgain(): void
    {
        $reservation = $this->hold(Counter::march('18:00', '22:00'));
        $this->shop->clock->sleep(3_600);
        $this->reservations->expireHolds();
        $this->shop->desk->expireHolds();
        self::assertSame(1, $this->free('projectors'));

        $this->reservations->confirm($reservation->id);
        self::assertSame(RentalStatus::Confirmed, $this->accessories($reservation)->status);
        self::assertSame(0, $this->free('projectors'));
    }

    public function testTheRoomAndItsAccessoriesMoveTogether(): void
    {
        $reservation = $this->hold(Counter::march('18:00', '22:00'));
        $this->reservations->confirm($reservation->id);
        $this->move($reservation, Counter::march('02 18:00', '02 22:00'));

        self::assertEquals(Counter::march('02 18:00', '02 22:00'), $this->accessories($reservation)->interval);
        self::assertEquals($reservation->interval(), $this->accessories($reservation)->interval);
    }

    public function testTheAccessoriesOfARoomRefusedElsewhereComeBackToItsFormerSpan(): void
    {
        $former = Counter::march('18:00', '22:00');
        $taken = Counter::march('02 18:00', '02 22:00');
        $reservation = $this->hold($former);
        $this->reservations->confirm($reservation->id);
        $this->reservations->book($this->room->id, $taken->start, $taken->end);

        $this->assertRefused($reservation, $taken);
        self::assertEquals($former, $this->accessories($reservation)->interval);
    }

    public function testTheAccessoriesOfARoomExpiredMeanwhileComeBackToItsFormerSpan(): void
    {
        $former = Counter::march('18:00', '22:00');
        $reservation = $this->hold($former);
        $this->shop->clock->sleep(3_600);
        $this->reservations->expireHolds();

        $this->assertRefused($reservation, Counter::march('02 18:00', '02 22:00'));
        self::assertEquals($former, $this->accessories($reservation)->interval);
    }

    private function assertRefused(Reservation $reservation, Interval $new): void
    {
        try {
            $this->move($reservation, $new);
        } catch (ReservationException) {
            return;
        }

        self::fail('The room moved.');
    }

    /**
     * As the documentation holds a room with its accessories.
     */
    private function hold(Interval $span): Reservation
    {
        $reservation = $this->reservations->hold($this->room->id, $span->start, $span->end, holder: 'account-7');

        try {
            $this->shop->desk->bookAccessories($this->room->id, $reservation->id, $reservation->interval(), 'account-7', ['microphones'], hold: true);
        } catch (RentalRefused $rentalRefused) {
            $this->reservations->cancel($reservation->id);

            throw $rentalRefused;
        }

        return $reservation;
    }

    /**
     * As the documentation moves a room.
     */
    private function move(Reservation $reservation, Interval $new): void
    {
        $former = $reservation->interval();
        $this->shop->desk->rescheduleFor($reservation->id, $new);

        try {
            $this->reservations->reschedule($reservation->id, $new->start, $new->end);
        } catch (ReservationException $reservationException) {
            $this->shop->desk->rescheduleFor($reservation->id, $former);

            throw $reservationException;
        }
    }

    private function accessories(Reservation $reservation): Rental
    {
        $rentals = $this->shop->rentals->ofReference($reservation->id);
        self::assertCount(1, $rentals);

        return $rentals[0];
    }

    private function free(string $equipment): int
    {
        return $this->shop->availability->free($equipment, Counter::march('18:00', '22:00'));
    }
}
