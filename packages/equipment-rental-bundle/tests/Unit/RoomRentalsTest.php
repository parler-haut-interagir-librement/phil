<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Tests\Unit;

use Phil\EquipmentRental\Accessory;
use Phil\EquipmentRental\Rental;
use Phil\EquipmentRental\RentalStatus;
use Phil\EquipmentRental\Selection;
use Phil\EquipmentRentalBundle\Event\AccessoriesMissing;
use Phil\EquipmentRentalBundle\Integration\Reservation\RoomListener;
use Phil\EquipmentRentalBundle\Tests\Fixture\RecordingLogger;
use Phil\EquipmentRentalBundle\Tests\Fixture\RentalWorld;
use Phil\ReservationBundle\Domain\Event\ReservationCancelled;
use Phil\ReservationBundle\Domain\Event\ReservationConfirmed;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoomListener::class)]
final class RoomRentalsTest extends TestCase
{
    public function testTheAccessoriesFollowTheirRoom(): void
    {
        $world = RentalWorld::sqlite();
        $world->catalog->attach('studio', [new Accessory('camera', 4)]);

        $span = $world->span('2027-01-05 09:00', '2027-01-05 17:00');
        $rental = $world->desk->bookAccessories('studio', 'room-1', $span, 'card-1', hold: true);
        self::assertInstanceOf(Rental::class, $rental);
        $listener = new RoomListener($world->desk, $world->events);

        $listener->confirm(new ReservationConfirmed('room-1', 'studio'));
        self::assertSame(RentalStatus::Confirmed, $this->statusOf($world, $rental->id));

        $listener->cancel(new ReservationCancelled('room-1', 'studio'));
        self::assertSame(RentalStatus::Cancelled, $this->statusOf($world, $rental->id));
        self::assertSame([], $world->events->of(AccessoriesMissing::class));
    }

    public function testARoomConfirmedWithoutItsAccessoriesSaysSo(): void
    {
        $world = RentalWorld::sqlite();
        $world->catalog->attach('studio', [new Accessory('camera', 4)]);

        $span = $world->span('2027-01-05 09:00', '2027-01-05 17:00');
        $world->desk->bookAccessories('studio', 'room-1', $span, 'card-1', hold: true);
        $world->clock->sleep(1801);
        $world->desk->book(Selection::of('camera'), $span, 'card-2');

        $logger = new RecordingLogger();
        new RoomListener($world->desk, $world->events, $logger)->confirm(new ReservationConfirmed('room-1', 'studio'));
        self::assertSame('room-1', $world->events->of(AccessoriesMissing::class)[0]->reference);
        self::assertSame([['room' => 'studio', 'reservation' => 'room-1']], $logger->contexts);

        new RoomListener($world->desk)->confirm(new ReservationConfirmed('room-1', 'studio'));
        self::assertCount(1, $world->events->of(AccessoriesMissing::class));
    }

    private function statusOf(RentalWorld $world, string $rental): ?RentalStatus
    {
        return $world->rentals->get($rental)?->status;
    }
}
