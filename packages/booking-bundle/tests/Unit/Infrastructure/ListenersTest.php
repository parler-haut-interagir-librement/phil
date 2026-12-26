<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Infrastructure;

use Phil\AnalyticsBundle\Application\Contract\CounterStore;
use Phil\AnalyticsBundle\Application\Measure\ServerEventCounter;
use Phil\AnalyticsBundle\Domain\ValueObject\CounterKey;
use Phil\AnalyticsBundle\Infrastructure\Collection\ConfiguredCollectionProjection;
use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\DepositState;
use Phil\BookingBundle\Domain\Event\AppointmentCancelled;
use Phil\BookingBundle\Infrastructure\Analytics\CountCancellations;
use Phil\BookingBundle\Infrastructure\EventListener\ReleaseExpiredHold;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\ReservationBundle\Domain\Event\ReservationExpired;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(CountCancellations::class)]
#[CoversClass(ReleaseExpiredHold::class)]
final class ListenersTest extends TestCase
{
    public function testACancellationIsCountedWithItsReason(): void
    {
        $counted = [];
        $store = $this->createMock(CounterStore::class);
        $store->expects(self::exactly(10))->method('increment')->willReturnCallback(static function (CounterKey $key) use (&$counted): void {
            $counted[] = $key->dimension.'='.$key->value;
        });
        $projection = new ConfiguredCollectionProjection(['shop' => [
            'origins' => ['https://shop.example'], 'routes' => [], 'status' => 'active', 'goals' => [], 'forms' => [], 'click_names' => [],
            'dimensions' => ['reason' => ['other', 'unavailable'], 'type' => ['consultation'], 'by' => ['holder', 'organiser']],
            'server_events' => ['appointment_cancelled'],
        ]]);
        $listener = new CountCancellations(new ServerEventCounter($projection, $store, new MockClock('2027-03-01')), 'shop');

        $listener(new AppointmentCancelled('r-1', 'consultation', false, CancellationReason::Unavailable));
        $listener(new AppointmentCancelled('r-2', 'consultation', true, null));
        // A type the site does not declare is dropped, the rest counted.
        $listener(new AppointmentCancelled('r-3', 'secret', false, CancellationReason::FoundElsewhere));

        self::assertSame([
            'event=appointment_cancelled', 'reason=unavailable', 'type=consultation', 'by=holder',
            'event=appointment_cancelled', 'reason=other', 'type=consultation', 'by=organiser',
            'event=appointment_cancelled', 'by=holder',
        ], $counted);
    }

    public function testAHoldThatExpiresGivesBackWhatItTook(): void
    {
        $world = new World();
        $held = $world->bookings->book('coaching', World::at('2027-03-03 10:00'), World::guest());
        $listener = new ReleaseExpiredHold($world->bookings);
        $world->clock->modify('+15 minutes');
        $world->reservations->expireHolds();

        $listener(new ReservationExpired($held->reservation, $world->anne->id));
        self::assertSame(DepositState::Lapsed, $held->depositState());

        // Reservations made without the page expire as well.
        $listener(new ReservationExpired('another', $world->anne->id));
    }
}
