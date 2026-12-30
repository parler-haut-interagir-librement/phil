<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Infrastructure;

use Phil\BookingBundle\Domain\CancellationReason;
use Phil\BookingBundle\Domain\Model\GuestAppointment;
use Phil\BookingBundle\Domain\Model\SessionPackage;
use Phil\BookingBundle\Infrastructure\EventListener\ForgetHeldAppointments;
use Phil\BookingBundle\Infrastructure\Privacy\BookingPrivacy;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\ReservationBundle\Domain\Event\HolderErasing;
use Phil\ReservationBundle\Infrastructure\Privacy\ReservationPrivacy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(BookingPrivacy::class)]
#[CoversClass(ForgetHeldAppointments::class)]
final class BookingPrivacyTest extends TestCase
{
    private World $world;

    private BookingPrivacy $privacy;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->privacy = new BookingPrivacy($this->world->guests, $this->world->packages);
    }

    public function testWhatIsKnownOfAPerson(): void
    {
        $coaching = $this->world->bookings->book('coaching', World::at('2027-03-03 11:00'), World::guest('Ada', note: 'Ring'), holder: 'user-1');
        $this->world->bookings->depositPaid($coaching->reservation);
        $this->world->bookings->cancel($coaching->reservation, CancellationReason::Other);

        $package = $this->world->packages->sell('user-1', 3, World::dollars('60.00'), ['consultation'], $this->world->clock->now()->modify('+1 year'));
        $booked = $this->world->bookings->book('consultation', World::at('2027-03-04 11:00'), World::guest(), holder: 'user-1', package: $package->id);

        self::assertSame('booking', $this->privacy->module()->value);
        self::assertSame([
            'appointments' => [
                [
                    'reservation' => $coaching->reservation, 'type' => 'coaching', 'name' => 'Ada', 'email' => 'ada@example.org', 'note' => 'Ring', 'locale' => 'en',
                    'booked_at' => '2027-03-01T12:00:00+00:00', 'ends_at' => $coaching->endsAt()->format(\DATE_ATOM), 'deposit' => '20.00', 'deposit_state' => 'refunded', 'cancellation_reason' => 'other',
                ],
                [
                    'reservation' => $booked->reservation, 'type' => 'consultation', 'name' => 'Ada Lovelace', 'email' => 'ada@example.org', 'note' => null, 'locale' => 'en',
                    'booked_at' => '2027-03-01T12:00:00+00:00', 'ends_at' => $booked->endsAt()->format(\DATE_ATOM), 'deposit' => null, 'deposit_state' => null, 'cancellation_reason' => null,
                ],
            ],
            'packages' => [
                ['id' => $package->id, 'types' => ['consultation'], 'sessions' => 3, 'left' => 2, 'session_value' => '60.00', 'currency' => 'CAD', 'bought_at' => '2027-03-01T12:00:00+00:00', 'expires_at' => '2028-03-01T12:00:00+00:00'],
            ],
        ], $this->privacy->export(DataSubject::fromString('user-1')));
    }

    public function testNothingIsKnownOfAStranger(): void
    {
        self::assertSame([], $this->privacy->export(DataSubject::fromString('user-2')));
    }

    public function testAPackageAloneIsExported(): void
    {
        $this->world->packages->sell('user-2', 1, World::dollars('60.00'));
        $export = $this->privacy->export(DataSubject::fromString('user-2'));
        self::assertSame('{"packages":[null]}', json_encode(array_map(static fn (mixed $rows): array => array_column(\is_array($rows) ? $rows : [], 'expires_at'), $export)));
        self::assertSame([], new BookingPrivacy($this->world->guests)->export(DataSubject::fromString('user-2')));
    }

    public function testAnErasureLeavesThePackages(): void
    {
        $this->world->packages->sell('user-1', 1, World::dollars('60.00'));
        $this->world->bookings->book('consultation', World::at('2027-03-04 11:00'), World::guest(), holder: 'user-1');

        $kept = $this->world->bookings->book('consultation', World::at('2027-03-04 13:00'), World::guest());

        self::assertEquals(ErasureReport::of('booking', [GuestAppointment::TABLE => ErasureEffect::Deleted, SessionPackage::TABLE => ErasureEffect::Survives]), $this->privacy->erase(DataSubject::fromString('user-1')));
        self::assertSame([1, 1, 2], [$this->world->count(GuestAppointment::TABLE), $this->world->count(SessionPackage::TABLE), $this->world->count('phil_reservation')]);
        self::assertSame([$kept], $this->world->guests->about('ada@example.org'));

        self::assertEquals(ErasureReport::of('booking', [GuestAppointment::TABLE => ErasureEffect::Deleted]), new BookingPrivacy($this->world->guests)->erase(DataSubject::fromString('ada@example.org')));
        self::assertSame(0, $this->world->count(GuestAppointment::TABLE));
    }

    public function testAnErasureStartedByTheReservationsLeavesNoAppointment(): void
    {
        $this->world->bookings->book('consultation', World::at('2027-03-04 11:00'), World::guest(), holder: 'user-1');
        $kept = $this->world->bookings->book('consultation', World::at('2027-03-04 13:00'), World::guest(), holder: 'User-1');
        // A reservation made without the page has no appointment.
        $this->world->reservations->book($this->world->anne->id, World::at('2027-03-05 11:00'), World::at('2027-03-05 12:00'), holder: 'user-1');
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(HolderErasing::class, new ForgetHeldAppointments($this->world->guests));

        new ReservationPrivacy($this->world->reservationRows, $dispatcher)->erase(DataSubject::fromString('user-1'));

        self::assertSame([1, 3], [$this->world->count(GuestAppointment::TABLE), $this->world->count('phil_reservation')]);
        self::assertSame([$kept], $this->world->guests->about('User-1'));
        self::assertSame([], $this->world->guests->about('ada@example.org'));
        self::assertSame([], $this->privacy->export(DataSubject::fromString('user-1')));
    }
}
