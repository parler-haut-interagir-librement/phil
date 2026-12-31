# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/availability` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- `Absence` and `AbsenceReason`: a span when a person or a resource takes no booking, with a note for visitors, another
  for the team, and a reason shown only on request.
- `Forwarder`: who takes a booking asked of a resource that is away, from one absence to the next, with a guard against
  loops.
- `OverlapAlert`: the bookings already accepted that a new or changed absence overlaps.
- `ResourceAvailability` and `DateException`: the usual hours of a resource, closed on holidays, replaced on some days,
  less its absences, for the `Bookable` of `phil/reservation`.
- `HolidayCalendar` and `AlmanacHolidays`: holidays computed by `phil/almanac` or given, less those worked.
- `FeedRefresher`, `DailyRefresh` and `HolidayExpander`: feeds of holidays read each day at a fixed time, the last
  holidays kept when one fails.
- `CalendarImportHolidays`: reads an iCalendar address with `phil/calendar-import`, when it is installed; `FeedProblem`
  tells why a feed gave no holidays, without its address.
- The ports `AbsenceBook`, `HolidaySource` and `FeedStateStore`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
