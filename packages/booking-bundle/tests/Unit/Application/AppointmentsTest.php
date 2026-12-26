<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\BookingBundle\Application\Appointments;
use Phil\BookingBundle\Application\AppointmentTypes;
use Phil\BookingBundle\Application\Exception\AppointmentRefused;
use Phil\BookingBundle\Domain\ChargeReason;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Domain\ValueObject\AwayPeriod;
use Phil\BookingBundle\Domain\ValueObject\CancellationPolicy;
use Phil\BookingBundle\Tests\Fixture\Away;
use Phil\BookingBundle\Tests\Fixture\InMemoryReservations;
use Phil\BookingBundle\Tests\Fixture\InMemoryResources;
use Phil\BookingBundle\Tests\Fixture\RecordingCharges;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Exception\NotFound;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Phil\ReservationBundle\Domain\Model\Reservation;
use Phil\ReservationBundle\Domain\Status\ReservationStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(Appointments::class)]
#[CoversClass(AppointmentRefused::class)]
final class AppointmentsTest extends TestCase
{
    private InMemoryResources $resources;

    private InMemoryReservations $reservations;

    private MockClock $clock;

    private RecordingCharges $charges;

    private BookableResource $coach;

    private BookableResource $room;

    protected function setUp(): void
    {
        $this->resources = new InMemoryResources();
        $this->reservations = new InMemoryReservations();
        $this->clock = new MockClock($this->at('2026-12-09 12:00'));
        $this->charges = new RecordingCharges();
        $this->coach = BookableResource::create('Anne', 1, 'America/Toronto');
        $this->coach->openOn([1 => [[540, 1020]], 2 => [[540, 1020]], 3 => [[540, 1020]], 4 => [[540, 1020]], 5 => [[540, 1020]]]);
        $this->coach->restrict(slotStep: 30);

        $this->room = BookableResource::create('Salle B', 1, 'America/Toronto');

        $this->resources->save($this->coach);
        $this->resources->save($this->room);
    }

    public function testTheFreeStartsOfTheFirstLengthOffered(): void
    {
        $this->service()->book('consultation', $this->at('2026-12-10 10:00'));

        $slots = $this->service()->slots('consultation', $this->at('2026-12-10 09:00'), $this->at('2026-12-10 12:00'));

        self::assertSame(['09:00', '09:30', '10:30', '11:00', '11:30'], array_map(static fn (Interval $slot): string => $slot->start->format('H:i'), $slots));
    }

    public function testTheFreeStartsOfAnotherLengthUpToALimit(): void
    {
        $slots = $this->service()->slots('consultation', $this->at('2026-12-10 09:00'), $this->at('2026-12-10 12:00'), 60, 2);

        self::assertSame([['09:00', '10:00'], ['10:00', '11:00']], array_map(static fn (Interval $slot): array => [$slot->start->format('H:i'), $slot->end->format('H:i')], $slots));
    }

    public function testTheStartsGoByTheStepOfTheType(): void
    {
        $slots = $this->service()->slots('atelier', $this->at('2026-12-10 09:00'), $this->at('2026-12-10 10:30'));

        self::assertSame([['09:00', '10:00'], ['09:15', '10:15'], ['09:30', '10:30']], array_map(static fn (Interval $slot): array => [$slot->start->format('H:i'), $slot->end->format('H:i')], $slots));
    }

    public function testTheStepHoldsForEveryLengthOffered(): void
    {
        $slots = $this->service()->slots('atelier', $this->at('2026-12-10 09:00'), $this->at('2026-12-10 10:00'), 30);

        self::assertSame(['09:00', '09:15', '09:30'], array_map(static fn (Interval $slot): string => $slot->start->format('H:i'), $slots));
    }

    public function testAStepLongerThanTheLengthLeavesTimeBetweenTheStarts(): void
    {
        $slots = $this->service()->slots('pause', $this->at('2026-12-10 09:00'), $this->at('2026-12-10 11:00'));

        self::assertSame(['09:00', '10:00'], array_map(static fn (Interval $slot): string => $slot->start->format('H:i'), $slots));
    }

    public function testTheGridOfTheResourceStillRefusesAStepOffIt(): void
    {
        $slots = $this->service()->slots('appel', $this->at('2026-12-10 09:00'), $this->at('2026-12-10 10:30'));

        self::assertSame(['09:00', '09:30', '10:00'], array_map(static fn (Interval $slot): string => $slot->start->format('H:i'), $slots));
    }

    public function testAtMostAHundredStartsAreListedByDefault(): void
    {
        self::assertCount(100, $this->service()->slots('visite', $this->at('2026-12-14 00:00'), $this->at('2026-12-19 00:00')));
    }

    public function testALengthNotOfferedIsRefusedBeforeTheResourceIsAsked(): void
    {
        $this->expectException(AppointmentRefused::class);
        $this->expectExceptionMessageIs('The appointment type "consultation" does not offer 45 minutes.');

        $this->service()->slots('consultation', $this->at('2026-12-10 09:00'), $this->at('2026-12-10 12:00'), 45);
    }

    public function testAnAppointmentIsBookedForTheFirstLength(): void
    {
        $appointment = $this->service()->book('consultation', $this->at('2026-12-10 10:00'), holder: 'ana');

        self::assertSame(ReservationStatus::Confirmed, $appointment->status());
        self::assertSame([$this->coach->id, '10:00', '10:30', 'ana', 1], [$appointment->resource()->id, $appointment->interval()->start->format('H:i'), $appointment->interval()->end->format('H:i'), $appointment->holder(), $appointment->quantity()]);
    }

    public function testAnAppointmentIsHeldForAnotherLength(): void
    {
        $appointment = $this->service()->hold('consultation', new DateTimeImmutable('2026-12-10 15:00', new DateTimeZone('UTC')), 60, 'ana');

        self::assertSame(ReservationStatus::Held, $appointment->status());
        self::assertSame(['10:00', '11:00', 'ana'], [$appointment->interval()->start->format('H:i'), $appointment->interval()->end->format('H:i'), $appointment->holder()]);
    }

    public function testAHoldOfALengthNotOfferedIsRefused(): void
    {
        $this->expectException(AppointmentRefused::class);

        $this->service()->hold('consultation', $this->at('2026-12-10 10:00'), 90);
    }

    public function testABookingOfALengthNotOfferedIsRefused(): void
    {
        $this->expectException(AppointmentRefused::class);

        $this->service()->book('consultation', $this->at('2026-12-10 10:00'), 90);
    }

    public function testTheResourceStillRefusesAStartTaken(): void
    {
        $this->service()->book('consultation', $this->at('2026-12-10 10:00'));

        $this->expectException(ReservationRefused::class);

        $this->service()->book('consultation', $this->at('2026-12-10 10:00'), 60);
    }

    public function testAnAppointmentIsMovedWithItsLengthBeforeTheNotice(): void
    {
        $appointment = $this->service()->book('consultation', $this->at('2026-12-11 10:00'), 60);

        $moved = $this->service()->reschedule('consultation', $appointment->id, $this->at('2026-12-11 14:00'));

        self::assertSame(['14:00', '15:00'], [$moved->interval()->start->format('H:i'), $moved->interval()->end->format('H:i')]);
    }

    public function testAnAppointmentPastItsNoticeIsNotMoved(): void
    {
        $appointment = $this->service()->book('consultation', $this->at('2026-12-10 11:00'));

        $this->expectException(AppointmentRefused::class);
        $this->expectExceptionMessageIs(\sprintf('The appointment "%s" is past its notice: it is no longer moved.', $appointment->id));

        $this->service()->reschedule('consultation', $appointment->id, $this->at('2026-12-11 14:00'));
    }

    public function testATypeThatIsNotMovedRefusesAMove(): void
    {
        $appointment = $this->service()->book('visite', $this->at('2026-12-20 10:00'));

        $this->expectException(AppointmentRefused::class);
        $this->expectExceptionMessageIs('An appointment of the type "visite" is not moved once booked.');

        $this->service()->reschedule('visite', $appointment->id, $this->at('2026-12-21 10:00'));
    }

    public function testAnAppointmentOfAnotherTypeIsNotMoved(): void
    {
        $appointment = $this->service()->book('visite', $this->at('2026-12-20 10:00'));

        $this->expectException(AppointmentRefused::class);
        $this->expectExceptionMessageIs(\sprintf('The reservation "%s" is not an appointment of the type "consultation".', $appointment->id));

        $this->service()->reschedule('consultation', $appointment->id, $this->at('2026-12-21 10:00'));
    }

    public function testAMissingReservationIsNotFound(): void
    {
        $this->expectException(NotFound::class);
        $this->expectExceptionMessageIs('No reservation "r-0".');

        $this->service()->cancel('consultation', 'r-0');
    }

    public function testACancellationOnTimeCostsNothing(): void
    {
        $appointment = $this->service()->book('consultation', $this->at('2026-12-10 12:00'));

        self::assertNull($this->service()->cancel('consultation', $appointment->id));
        self::assertSame(ReservationStatus::Cancelled, $this->stored($appointment)->status());
        self::assertSame([], $this->charges->charges);
    }

    public function testALateCancellationIsChargedItsFee(): void
    {
        $appointment = $this->service()->book('consultation', $this->at('2026-12-10 11:30'), holder: 'ana');

        $charge = $this->service()->cancel('consultation', $appointment->id);

        self::assertNotNull($charge);
        self::assertSame([ChargeReason::LateCancellation, $appointment->id, 'ana', 2500], [$charge->reason, $charge->reservationId, $charge->holder, $charge->amount->minorUnits]);
        self::assertSame([$charge], $this->charges->charges);
        self::assertSame(ReservationStatus::Cancelled, $this->stored($appointment)->status());
    }

    public function testACancellationByTheOrganiserIsNeverCharged(): void
    {
        $appointment = $this->service()->book('consultation', $this->at('2026-12-10 11:30'));

        self::assertNull($this->service()->cancel('consultation', $appointment->id, byOrganiser: true));
        self::assertSame(ReservationStatus::Cancelled, $this->stored($appointment)->status());
        self::assertSame([], $this->charges->charges);
    }

    public function testAHoldCancelledLateIsNotCharged(): void
    {
        $appointment = $this->service()->hold('consultation', $this->at('2026-12-10 11:30'));

        self::assertNull($this->service()->cancel('consultation', $appointment->id));
        self::assertSame([], $this->charges->charges);
    }

    public function testWithoutACommerceSideTheFeeIsReturnedAndNothingCharged(): void
    {
        $service = $this->service(false);
        $appointment = $service->book('consultation', $this->at('2026-12-10 11:30'));

        self::assertSame(2500, $service->cancel('consultation', $appointment->id)?->amount->minorUnits);
        self::assertSame([], $this->charges->charges);
    }

    public function testANoShowIsChargedItsFeeAndKeepsTheTime(): void
    {
        $appointment = $this->service()->book('consultation', $this->at('2026-12-10 10:00'), holder: 'ana');
        $this->clock->modify('2026-12-10 10:00');

        $charge = $this->service()->noShow('consultation', $appointment->id);

        self::assertNotNull($charge);
        self::assertSame([ChargeReason::NoShow, 'ana', 4000, 'booking-no-show-'.$appointment->id], [$charge->reason, $charge->holder, $charge->amount->minorUnits, $charge->idempotencyKey()]);
        self::assertSame([$charge], $this->charges->charges);
        self::assertSame(ReservationStatus::Confirmed, $this->stored($appointment)->status());
    }

    public function testANoShowWithoutAFeeCostsNothing(): void
    {
        $appointment = $this->service()->book('visite', $this->at('2026-12-10 10:00'));
        $this->clock->modify('2026-12-10 10:30');

        self::assertNull($this->service()->noShow('visite', $appointment->id));
        self::assertSame([], $this->charges->charges);
    }

    public function testAnAppointmentThatHasNotStartedIsNotMissed(): void
    {
        $appointment = $this->service()->book('consultation', $this->at('2026-12-10 10:00'));
        $this->clock->modify('2026-12-10 09:59:59');

        $this->expectException(AppointmentRefused::class);
        $this->expectExceptionMessageIs(\sprintf('The appointment "%s" has not started: it is not missed yet.', $appointment->id));

        $this->service()->noShow('consultation', $appointment->id);
    }

    public function testAHoldIsNotMissed(): void
    {
        $appointment = $this->service()->hold('consultation', $this->at('2026-12-10 10:00'));
        $this->clock->modify('2026-12-10 10:30');

        $this->expectException(AppointmentRefused::class);
        $this->expectExceptionMessageIs(\sprintf('The appointment "%s" is not confirmed: it cannot be missed.', $appointment->id));

        $this->service()->noShow('consultation', $appointment->id);
    }

    public function testAStepOfOneMinuteTakesEveryMinute(): void
    {
        $world = new World();
        $appointments = new Appointments($world->reservations, $world->reservationRows, $world->resources, new AppointmentTypes(new AppointmentType('any', $world->anne->id, [30], step: 1)), $world->clock);

        self::assertTrue($appointments->isFree('any', World::at('2027-03-03 10:01')));
        self::assertEquals(World::at('2027-03-03 10:01'), $appointments->book('any', World::at('2027-03-03 10:01'))->interval()->start);
    }

    private function service(bool $charges = true): Appointments
    {
        $cad = Currency::of('CAD');
        $types = new AppointmentTypes(
            new AppointmentType('consultation', $this->coach->id, [30, 60], new CancellationPolicy(1440, Money::of(2500, $cad), Money::of(4000, $cad))),
            new AppointmentType('visite', $this->room->id, [60], new CancellationPolicy(60, reschedulable: false)),
            new AppointmentType('atelier', $this->room->id, [60, 30], step: 15),
            new AppointmentType('pause', $this->room->id, [30], step: 60),
            new AppointmentType('appel', $this->coach->id, [30], step: 15),
        );

        return new Appointments(new Reservations($this->resources, $this->reservations, $this->clock), $this->reservations, $this->resources, $types, $this->clock, $charges ? $this->charges : null);
    }

    private function stored(Reservation $appointment): Reservation
    {
        $stored = $this->reservations->get($appointment->id);
        self::assertInstanceOf(Reservation::class, $stored);

        return $stored;
    }

    private function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('America/Toronto'));
    }

    public function testAnAppointmentLastsItsLengthWhenTheClocksGoBack(): void
    {
        $this->coach->openOn([7 => [[0, 1_440]]]);
        $this->clock->modify('2026-10-30 12:00');
        $start = new DateTimeImmutable('2026-11-01T01:00:00-04:00')->setTimezone(new DateTimeZone('America/Toronto'));
        $appointment = $this->service()->book('consultation', $start, 60);

        self::assertSame($start->getTimestamp() + 3_600, $appointment->interval()->end->getTimestamp());
    }

    public function testAStartOffTheStepIsRefusedEverywhere(): void
    {
        $service = $this->service();
        $booked = $service->book('atelier', $this->at('2026-12-10 10:15'), 30);
        $off = $this->at('2026-12-10 11:10');

        self::assertFalse($service->isFree('atelier', $off));

        foreach ([static fn (): Reservation => $service->book('atelier', $off), static fn (): Reservation => $service->hold('atelier', $off), static fn (): Reservation => $service->reschedule('atelier', $booked->id, $off)] as $work) {
            try {
                $work();
                self::fail('The start is off the step.');
            } catch (AppointmentRefused $appointmentRefused) {
                self::assertSame('The appointments of the type "atelier" start every 15 minutes from midnight: this start is not one.', $appointmentRefused->getMessage());
                self::assertNull($appointmentRefused->away);
            }
        }

        self::assertEquals($this->at('2026-12-10 11:15'), $service->reschedule('atelier', $booked->id, $this->at('2026-12-10 11:15'))->interval()->start);
    }

    public function testAMoveWithoutAStepKeepsToTheLengthBooked(): void
    {
        $booked = $this->service()->book('consultation', $this->at('2026-12-11 10:30'), 30);
        self::assertEquals($this->at('2026-12-11 11:30'), $this->service()->reschedule('consultation', $booked->id, $this->at('2026-12-11 11:30'))->interval()->start);

        $long = $this->service()->book('consultation', $this->at('2026-12-11 13:00'), 60);
        $this->expectException(AppointmentRefused::class);
        $this->service()->reschedule('consultation', $long->id, $this->at('2026-12-11 14:30'));
    }

    /**
     * @return iterable<string, array{string, int, string, bool}>
     */
    public static function starts(): iterable
    {
        yield 'seven minutes do not divide the day: 1435 minutes' => ['America/Toronto', 7, '2026-12-10 23:55', true];
        yield 'the grid starts over at midnight' => ['America/Toronto', 7, '2026-12-11 00:00', true];
        yield 'two minutes after midnight' => ['America/Toronto', 7, '2026-12-11 00:02', false];
        yield 'fifty minutes' => ['America/Toronto', 50, '2026-12-10 23:20', true];
        yield 'an hour on fifty minutes' => ['America/Toronto', 50, '2026-12-10 01:00', false];
        yield 'half an hour off UTC' => ['Asia/Kolkata', 60, '2026-12-10 10:00', true];
        yield 'half past, half an hour off UTC' => ['Asia/Kolkata', 60, '2026-12-10 10:30', false];
        yield 'three quarters off UTC' => ['Asia/Kathmandu', 60, '2026-12-10 10:00', true];
        yield 'a second late' => ['America/Toronto', 1, '2026-12-10 10:00:01', false];
        // The clocks went back at 2:00: 3:00 is four hours after midnight.
        yield 'a day of 25 hours, on four hours' => ['America/Toronto', 240, '2027-11-07 03:00', true];
        yield 'a day of 25 hours, off four hours' => ['America/Toronto', 240, '2027-11-07 04:00', false];
        yield 'a day of 23 hours, on four hours' => ['America/Toronto', 240, '2027-03-14 05:00', true];
        yield 'a day of 23 hours, off four hours' => ['America/Toronto', 240, '2027-03-14 04:00', false];
    }

    #[DataProvider('starts')]
    public function testTheStepCountsFromMidnightOnTheResourcesClock(string $timezone, int $step, string $start, bool $taken): void
    {
        $this->room->moveTo($timezone);
        $service = $this->withTypes(new AppointmentType('pas', $this->room->id, [30], step: $step));
        $moment = new DateTimeImmutable($start, new DateTimeZone($timezone));

        self::assertSame($taken, $service->isFree('pas', $moment->setTimezone(new DateTimeZone('UTC'))));
        // The page lists the same starts.
        $listed = array_any($service->slots('pas', $moment, $moment->modify('+1 hour')), static fn (Interval $slot): bool => $slot->from === $moment->getTimestamp());
        self::assertSame($taken, $listed);
    }

    public function testATimeAwayIsNeitherListedNorBooked(): void
    {
        $away = new Away();
        $away->periods = [new AwayPeriod($this->interval('2026-12-10 10:15', '2026-12-10 11:00'), 'On holiday'), new AwayPeriod($this->interval('2026-12-10 13:00', '2026-12-10 14:00'))];

        $service = $this->withTypes(new AppointmentType('visite', $this->room->id, [30]), away: $away);

        self::assertSame(['09:30', '11:00', '11:30', '12:00', '12:30', '14:00'], $this->times($service->slots('visite', $this->at('2026-12-10 09:30'), $this->at('2026-12-10 14:30'))));
        self::assertEquals([[$this->room->id, $this->interval('2026-12-10 09:30', '2026-12-10 14:30')]], $away->asked);
        self::assertSame(['09:30', '11:00'], $this->times($service->slots('visite', $this->at('2026-12-10 09:30'), $this->at('2026-12-10 14:30'), limit: 2)));
        self::assertSame([], $service->slots('visite', $this->at('2026-12-10 09:30'), $this->at('2026-12-10 14:30'), limit: -1));
        self::assertFalse($service->isFree('visite', $this->at('2026-12-10 10:00')));

        try {
            $service->book('visite', $this->at('2026-12-10 10:30'));
            self::fail('Nobody is there.');
        } catch (AppointmentRefused $appointmentRefused) {
            self::assertSame($away->periods[0], $appointmentRefused->away);
            self::assertSame('The start meets a time when the resource is away.', $appointmentRefused->getMessage());
        }

        $booked = $service->book('visite', $this->at('2026-12-10 11:00'));
        $this->expectException(AppointmentRefused::class);
        $service->reschedule('visite', $booked->id, $this->at('2026-12-10 13:30'));
    }

    public function testATimeAwayHidesNoStartBehindTheLimit(): void
    {
        $away = new Away();
        $away->periods = [new AwayPeriod($this->interval('2026-12-10 00:00', '2026-12-10 16:39'))];

        $service = $this->withTypes(new AppointmentType('visite', $this->room->id, [1]), away: $away);

        // 999 starts are away: the thousandth is the first one listed, and the last one read.
        self::assertSame(['16:39'], $this->times($service->slots('visite', $this->at('2026-12-10 00:00'), $this->at('2026-12-11 00:00'), limit: 5)));
    }

    public function testAPrepaidAppointmentOwesNoFee(): void
    {
        $cancelled = $this->service()->book('consultation', $this->at('2026-12-10 10:00'));
        $missed = $this->service()->book('consultation', $this->at('2026-12-10 11:00'));
        $this->clock->modify('2026-12-10 09:00');
        self::assertNull($this->service()->cancel('consultation', $cancelled->id, prepaid: true));
        $this->clock->modify('2026-12-10 11:00');
        self::assertNull($this->service()->noShow('consultation', $missed->id, prepaid: true));
        self::assertSame([], $this->charges->charges);
    }

    public function testAResourceGoneOrInactiveTakesNothing(): void
    {
        $this->room->activate(false);

        foreach ([$this->room->id, 'unknown'] as $resource) {
            $service = $this->withTypes(new AppointmentType('visite', $resource, [30]));

            foreach ([fn (): bool => $service->isFree('visite', $this->at('2026-12-10 10:00')), fn (): array => $service->slots('visite', $this->at('2026-12-10 10:00'), $this->at('2026-12-10 11:00'))] as $work) {
                try {
                    $work();
                    self::fail('The resource takes no reservation.');
                } catch (NotFound $notFound) {
                    self::assertStringContainsString($resource, $notFound->getMessage());
                }
            }
        }
    }

    private function withTypes(AppointmentType $type, ?Away $away = null): Appointments
    {
        return new Appointments(new Reservations($this->resources, $this->reservations, $this->clock), $this->reservations, $this->resources, new AppointmentTypes($type), $this->clock, $this->charges, $away);
    }

    private function interval(string $from, string $until): Interval
    {
        return new Interval($this->at($from), $this->at($until));
    }

    /**
     * @param list<Interval> $slots
     *
     * @return list<string>
     */
    private function times(array $slots): array
    {
        return array_map(static fn (Interval $slot): string => $slot->start->format('H:i'), $slots);
    }
}
