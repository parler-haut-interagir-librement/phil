# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the absences in a database | Implement `Phil\Availability\Contract\AbsenceBook` |
| Read holidays published in another format than iCalendar | Implement `Phil\Availability\Contract\HolidaySource`; `CalendarImportHolidays` reads iCalendar, see [Holidays](holidays.md#reading-an-icalendar-address) |
| Keep what was read of each feed | Implement `Phil\Availability\Contract\FeedStateStore`, with `FeedState::toArray()` and `fromArray()` |
| Take the usual hours from elsewhere | Pass any `Phil\Reservation\Contract\Availability` to `ResourceAvailability` |
| Add holidays from another source | Pass your own `Holiday` objects to `HolidayCalendar` |
| Write the messages, in any language | Translate the values of `AbsenceReason`; the library writes none |
| Catch the library's errors | Every exception implements `Phil\Availability\Exception\AvailabilityException` |

A `HolidaySource` reads an address a person typed: it must refuse private networks, and bound the time and the bytes of
a read. The message of its `HolidaySourceFailed` is kept: leave the address out of it.

The library dispatches no event: the application dispatches its own when it saves an absence or raises an alert.
