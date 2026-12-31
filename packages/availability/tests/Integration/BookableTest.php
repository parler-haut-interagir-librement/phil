<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Integration;

use Phil\Availability\Absence;
use Phil\Availability\DateException;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\ResourceAvailability;
use Phil\Availability\Tests\Support\Time;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Bookable;
use Phil\Reservation\BookingRequest;
use Phil\Reservation\Interval;
use Phil\Reservation\ViolationCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The hours of a resource, read by the `Bookable` of `phil/reservation`.
 */
#[CoversClass(ResourceAvailability::class)]
final class BookableTest extends TestCase
{
    private function bookable(): Bookable
    {
        return new Bookable(availability: new ResourceAvailability(
            new WeeklyAvailability(array_fill(1, 5, [[540, 1020]]), Time::toronto()),
            Time::toronto(),
            new HolidayCalendar([new Holiday('canada-day', 'Canada Day', '2027-07-01')]),
            [new DateException('2027-07-03', [[1200, 1560]])],
            [new Absence('a-1', 'ana', Time::span('2027-07-02 12:00', '2027-07-02 13:00'))],
        ), timezone: Time::toronto());
    }

    private function refuses(Interval $asked): bool
    {
        return $this->bookable()->check(new BookingRequest($asked, Time::at('2027-06-01 09:00')), [])->has(ViolationCode::Unavailable);
    }

    public function testWhatFallsOutsideIsRefusedAsUnavailable(): void
    {
        self::assertTrue($this->refuses(Time::span('2027-07-01 10:00', '2027-07-01 11:00')), 'a holiday');
        self::assertTrue($this->refuses(Time::span('2027-07-02 11:30', '2027-07-02 12:30')), 'half in an absence');
        self::assertTrue($this->refuses(Time::span('2027-07-02 11:00', '2027-07-02 14:00')), 'around an absence');
        self::assertTrue($this->refuses(Time::span('2027-07-03 10:00', '2027-07-03 11:00')), 'before the evening');
        self::assertFalse($this->refuses(Time::span('2027-07-02 11:00', '2027-07-02 12:00')), 'up to an absence');
        self::assertFalse($this->refuses(Time::span('2027-07-03 23:00', '2027-07-04 01:00')), 'across midnight');
    }

    public function testEverySlotOfferedIsAccepted(): void
    {
        $slots = $this->bookable()->slots(Time::span('2027-07-01 00:00', '2027-07-06 00:00'), 60, [], Time::at('2027-06-01 09:00'));

        // Friday without noon, the evening of Saturday until 2:00, Monday.
        self::assertCount(7 + 6 + 8, $slots);

        foreach ($slots as $slot) {
            self::assertFalse($this->refuses($slot));
        }
    }
}
