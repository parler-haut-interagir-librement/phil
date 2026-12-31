# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/almanac` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- `Astronomy\EclipseViews::of()` and `EclipseView`: what a place, or the best placed of several, sees of a solar or lunar
  eclipse — total, annular, partial, by the penumbra, or nothing —, when it is greatest there, and the magnitude for the
  Sun.
- `EclipseRule::visibleFrom()` and its text, `solar eclipse visible from 45.5017 -73.5673, 48.8566 2.3522`: only the
  eclipses seen from one of the places at least. `EclipseRule::eclipses()` gives the eclipses of a period, not only their
  instants.
- `Astronomy\Moon::position()`, the Moon's longitude, latitude and distance by chapter 47 of Meeus; `Sun::distance()`,
  `Sun::obliquity()` and `Sun::nutation()`.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The lunar eclipse of 2027 July 18, which only grazes the penumbra, was missing, and so were ten others of NASA's
  catalog from 1001 to 2999, 2096 June 6 among them. The method gives the Moon's distance from the axis of the shadow as
  a solar eclipse has it, 1/389 too large for a lunar one: `gamma`, the magnitudes, the phases and, at the limit of two
  kinds, the kind of a lunar eclipse change a little with it.

## 0.2.0-alpha - 2026-12-08

### Added

- The comparison of the sunrises and sunsets with `date_sun_info()` asks PHP for the day in the place's own time zone:
  run in Toronto, it compared Sydney's January 1 with December 31.

## 0.1.0-alpha - 2026-11-12

### Added

- `Rule\Rule` and its kinds — `FixedDate`, `NthWeekday`, `RelativeWeekday`, `EasterSunday`, `DayOfYear`,
  `WeekdayOnMonthDay`, `MoonPhaseRule`, `SeasonRule`, `ChineseNewYearRule`, `EclipseRule`, `Offset` —, read from their
  text by `RuleParser` and written back by `__toString()`.
- `Definition`, `DateSpan`, `ComputedDate` and `Almanac`: the dates of a period, by start then title.
  `Rule\WithinTheYear`, implemented by every rule of the library: `Almanac::between()` reads only the years from
  which such a rule's dates can touch the period, one year for a month of a fixed date where four are read without it.
- `Astronomy\Seasons` and `Season`, `Astronomy\MoonPhases`, `MoonPhase` and `Phase`, `Astronomy\Sun`: equinoxes and
  solstices, the phases of the Moon and the Sun's longitude by the algorithms of Meeus, from 1000 to 3000; the
  Chinese New Year from 1001 to 2999.
- `Place`, `Astronomy\SunTimes`, `SolarDay`, `Crossing`, `Altitude` and `Twilight`: the solar noon, sunrise, sunset
  and the civil, nautical and astronomical twilights of a place on a day, the midnight sun and the polar night;
  `Sun::declination()`, `rightAscension()` and `equationOfTime()`; `InvalidPlace`.
- `Astronomy\Eclipses`, `SolarEclipse`, `SolarEclipseKind`, `LunarEclipse` and `LunarEclipseKind`: solar and lunar
  eclipses by chapter 54 of Meeus, their kind, γ and magnitudes, and the phases of a lunar eclipse;
  `Rule\EclipseRule`, read from `solar eclipse`, `total lunar eclipse` and the other kinds.
- `Easter`: Western and Orthodox Easter Sunday, 1583 to 4099.
- `ChineseNewYear`: the new year by the rules of China's calendar, leap months included; the year's animal and
  element. `ChineseNewYear::of()` computes a year once and keeps it for the process.
- `AlmanacException`, `InvalidRule`, `InvalidPlace` and `OutOfRange`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
