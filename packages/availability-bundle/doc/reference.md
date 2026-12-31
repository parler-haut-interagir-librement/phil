# Reference

## The services

| Service | What it does |
|---|---|
| `Application\Absences` | `record()`, `change()`, `remove()` and `overlapping()`. |
| `Application\SpecialDates` | `set()` and `remove()`. |
| `Application\AwayNotices` | `for()`: why a request is refused, and whom to ask instead. |
| `Application\HolidayFeeds` | `refreshDue()`, `refresh()` and `overview()`. |
| `Application\HolidayCalendars` | `of()`: the holidays a resource takes off. |
| `Application\AvailabilityPurge` | `run()`: deletes what is no longer kept. |
| `Application\StoredResourceHours` | The hours given to `phil/reservation-bundle`. |

`change()` throws `AbsenceConflict` when the absence was changed since the version read, and `AbsenceNotFound` when it was
removed.

## The routes

| Route | Path | Page |
|---|---|---|
| `phil_availability_absences` | `/` | The list; `?show=past` for those over |
| `phil_availability_absence_new` | `/new` | The form; `?resource=` chooses one |
| `phil_availability_absence` | `/{id}` | An absence |
| `phil_availability_absence_edit` | `/{id}/edit` | Its form |
| `phil_availability_absence_delete` | `/{id}/delete` | Its removal, confirmed |
| `phil_availability_resource` | `/resources/{resource}` | The settings of a resource, for a manager |
| `phil_availability_dates` | `/resources/{resource}/dates` | Its special dates |
| `phil_availability_date_delete` | `/resources/{resource}/dates/{day}/delete` | A day given its usual hours, in POST |
| `phil_availability_holidays` | `/holidays` | The calendars, for a manager |
| `phil_availability_holidays_refresh` | `/holidays/{feed}/refresh` | A feed read now, in POST |

## The commands

| Command | What it does |
|---|---|
| `phil:availability:purge` | Deletes the absences and the special dates no longer kept. |
| `phil:availability:refresh-holidays` | Reads the feeds that are due. |

The schedule `phil_availability` does both: the purge at 03:30 UTC, the feeds that are due every 15 minutes.

## Twig

| | |
|---|---|
| `availability_notice(resource, from, until, quantity = 1)` | An `AwayNotice`, or null when the time is open. |

The filters `availability_span`, `availability_moment` and `availability_hours` are for the templates of the bundle.

## The tables

| Table | One row for |
|---|---|
| `phil_availability_absence` | An absence |
| `phil_availability_date` | A resource and a day |
| `phil_availability_resource` | The settings of a resource |
| `phil_availability_feed` | The state of a feed, without its address |
