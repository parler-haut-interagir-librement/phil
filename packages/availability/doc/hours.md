# Hours

`ResourceAvailability` implements the `Availability` port of `phil/reservation`. Given to a `Bookable`, it refuses what
falls outside with the code `unavailable`, and `slots()` offers nothing there.

```php
use Phil\Availability\DateException;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayCalendar;
use Phil\Availability\ResourceAvailability;
use Phil\Reservation\Availability\WeeklyAvailability;
use Phil\Reservation\Bookable;

$zone = new DateTimeZone('America/Toronto');
$office = [[540, 1020]]; // 9:00 to 17:00

$availability = new ResourceAvailability(
    new WeeklyAvailability([1 => $office, 2 => $office, 3 => $office, 4 => $office, 5 => $office], $zone),
    $zone,
    new HolidayCalendar([new Holiday('canada-day', 'Canada Day', '2027-07-01')]),
    [
        DateException::closed('2027-12-24'),
        new DateException('2027-07-03', [[600, 960]]), // a Saturday, 10:00 to 16:00
    ],
    $absencesOfTheResource,
);

$bookable = new Bookable(availability: $availability, timezone: $zone);
```

## The order

1. The usual hours, from any `Availability`.
2. A holiday closes its days.
3. A `DateException` replaces the hours of its day, and wins over a holiday: that is how a resource opens on one.
4. The absences are taken away last. Nothing reopens them.

## A day with hours of its own

Ranges are in minutes from midnight. They start within the day and end by 2880, the midnight that ends the next day:
`[1200, 1560]` goes from 20:00 to 2:00, whatever the hours of the next day. Usual hours that cross midnight are cut at
the midnights of the day replaced.

Hours are read on the clock given: use the one of the usual hours. On a day the clock changes, a time that does not
exist is read as the time after the change.

A span that is not between the years 1001 and 9997 is never open, whatever the usual hours.

## Which absences to pass

Pass those of the resource alone, over the period read at least:

```php
$absences = $book->during('ana', $period);
```

## Telling why

`holidaysDuring()` gives the holidays that close a day of a span, and `absencesDuring()` the absences that overlap it, as
visitors read them:

```php
$decision = $bookable->check($request, $bookings);

if ($decision->has(ViolationCode::Unavailable)) {
    $holidays = $availability->holidaysDuring($request->interval);
    $absences = $availability->absencesDuring($request->interval);
}
```
