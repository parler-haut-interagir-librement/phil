# Reference

Every public type of the package, with its role. Those of the namespace `Internal` are not part of the API.

## Absences

| Type | Role |
|---|---|
| `Absence` | A span when a resource takes no booking: reason, notes, forwarding |
| `AbsenceReason` | The reasons, with stable string values |
| `PublicAbsence` | An absence as a visitor reads it |
| `AbsenceList` | Absences held in memory |
| `Forwarder` | Finds who takes a booking asked of a resource that is away |
| `ForwardAnswer` | Who takes it, the absences met and the resources asked |
| `OverlapAlert` | The accepted bookings an absence overlaps |
| `Contract\AbsenceBook` | The port of the absences the application keeps |

## Hours

| Type | Role |
|---|---|
| `ResourceAvailability` | When a resource can be booked: usual hours, holidays, days replaced, absences |
| `DateException` | Other hours on one day, or none |
| `CalendarDays` | Days written as `Y-m-d`, and their span on a clock |

## Holidays

| Type | Role |
|---|---|
| `Holidays\Holiday` | A holiday of one year: key, name, days |
| `Holidays\HolidayCalendar` | The holidays a resource is closed on, less those it works on |
| `Holidays\AlmanacHolidays` | Holidays computed by `phil/almanac` |
| `Holidays\HolidayFeed` | A calendar of holidays published at an address |
| `Holidays\HolidayEvent` | A whole-day event of a feed, repeated or not |
| `Holidays\HolidayExpander` | Lays out events as the holidays of a period |
| `Holidays\FeedRefresher` | Reads the feeds again, and keeps the last holidays when one fails |
| `Holidays\DailyRefresh` | When a feed is due: a fixed time each day, and a delay after a failure |
| `Holidays\FeedState` | The holidays last read of a feed, and its failure if any |
| `Holidays\CalendarImportHolidays` | Reads an iCalendar feed with `phil/calendar-import` |
| `Holidays\FeedProblem` | Why a feed gave no holidays |
| `Contract\HolidaySource` | The port that reads a feed |
| `Contract\FeedStateStore` | The port that keeps the states |

## Exceptions

| Type | Role |
|---|---|
| `Exception\AvailabilityException` | The marker of every exception of the library |
| `Exception\InvalidAbsence` | An absence that cannot be |
| `Exception\InvalidDay` | A day that is not one, or days in the wrong order |
| `Exception\InvalidDateException` | Hours of a day that cannot be |
| `Exception\InvalidHoliday` | A holiday, a calendar or an event that cannot be |
| `Exception\InvalidFeed` | A feed, its state or its schedule that cannot be |
| `Exception\HolidaySourceFailed` | A feed that gave no holidays this time |
