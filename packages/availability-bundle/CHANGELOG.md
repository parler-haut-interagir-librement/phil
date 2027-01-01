# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/availability-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- The development requirements accept `phil/calendar-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

## 0.1.0-alpha - 2027-01-01

### Added

- Absences of the resources of `phil/reservation-bundle`, respected by every new reservation through its `ResourceHours`
  port. The reservations already made stay; the page of the absence and the event `ReservationsOverlapped` name them.
- A replacement, always named to the visitor when it can take the same request.
- The reason of an absence, hidden from visitors and from managers until the box that shows it is checked, and a private
  note visitors never read.
- Special dates: hours that replace those of the week, or a closed day.
- Holidays read once a day from iCalendar feeds, whose addresses stay in the configuration, or computed by
  `phil/almanac-bundle`. A feed that fails keeps its last holidays; one whose state is damaged starts again and says so.
  They are read on the clock of `holidays.refresh.timezone`, UTC by default.
- The pages of a person, for their own absences, and of a manager, for every resource. English and French.
- The function `availability_notice()` for the pages of an application, and the times away of `phil/booking-bundle`.
- The absences in the views of `phil/calendar-bundle`, by the name of the resource alone, when turned on.
- `phil:availability:purge`, `phil:availability:refresh-holidays` and the schedule `phil_availability`. An absence is kept 90
  days after its end, or as long as the configuration says.
- The export and the erasure of a person's absences, with `phil/privacy-bundle`.
