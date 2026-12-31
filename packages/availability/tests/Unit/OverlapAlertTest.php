<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit;

use Phil\Availability\Absence;
use Phil\Availability\OverlapAlert;
use Phil\Availability\Tests\Support\Time;
use Phil\Reservation\Booking;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OverlapAlert::class)]
final class OverlapAlertTest extends TestCase
{
    private function absence(string $start, string $end, string $resource = 'ana'): Absence
    {
        return new Absence('a-1', $resource, Time::span('2027-03-02 '.$start, '2027-03-02 '.$end));
    }

    private function booking(string $id, string $start, string $end): Booking
    {
        return new Booking($id, Time::span('2027-03-02 '.$start, '2027-03-02 '.$end));
    }

    public function testTheBookingsOverlappedAreNamedByStart(): void
    {
        $absence = $this->absence('10:00', '12:00');
        $alert = OverlapAlert::of($absence, [
            $this->booking('ends-in-it', '11:30', '13:00'),
            $this->booking('touches-the-end', '12:00', '13:00'),
            $this->booking('inside', '10:30', '11:00'),
            $this->booking('touches-the-start', '09:00', '10:00'),
            $this->booking('around', '08:00', '18:00'),
        ]);

        self::assertNotNull($alert);
        self::assertSame($absence, $alert->absence);
        self::assertSame(['around', 'inside', 'ends-in-it'], $alert->bookingIds());
    }

    public function testNoBookingOverlappedRaisesNoAlert(): void
    {
        self::assertNull(OverlapAlert::of($this->absence('10:00', '12:00'), [$this->booking('b', '12:00', '13:00')]));
        self::assertNull(OverlapAlert::of($this->absence('10:00', '12:00'), []));
    }

    public function testALongerAbsenceNamesOnlyTheBookingsNotToldYet(): void
    {
        $bookings = [$this->booking('told', '10:00', '11:00'), $this->booking('new', '12:00', '13:00')];
        $alert = OverlapAlert::of($this->absence('10:00', '14:00'), $bookings, $this->absence('10:00', '12:00'));

        self::assertSame(['new'], $alert?->bookingIds());
    }

    public function testAShorterAbsenceNamesNothingAgain(): void
    {
        $bookings = [$this->booking('told', '10:00', '11:00')];

        self::assertNull(OverlapAlert::of($this->absence('10:00', '11:00'), $bookings, $this->absence('10:00', '12:00')));
    }

    public function testAnAbsenceGivenToAnotherResourceNamesAllOfItsBookings(): void
    {
        $bookings = [$this->booking('b', '10:00', '11:00')];
        $alert = OverlapAlert::of($this->absence('10:00', '12:00'), $bookings, $this->absence('10:00', '12:00', 'ben'));

        self::assertSame(['b'], $alert?->bookingIds());
    }

    public function testBookingsAreReadFromAGenerator(): void
    {
        $bookings = (function (): iterable {
            yield 'same key' => $this->booking('late', '11:00', '12:00');
            yield 'same key' => $this->booking('early', '10:00', '11:00');
        })();

        self::assertSame(['early', 'late'], OverlapAlert::of($this->absence('10:00', '12:00'), $bookings)?->bookingIds());
    }
}
