# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/timezone-display` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-16

### Added

- `DisplayTimeZone`: the zone the server writes a time in, the account's, else the event's, else the site's; never
  guessed from an IP address.
- `LocalTimeFormatter`, `DisplayedTime` and `FormattedTime`: a time written with ICU, its zone's abbreviation and
  city, the instant in UTC and the attributes of the `<time>` element the browser rewrites; `FormatStyle` names the
  styles as `Intl.DateTimeFormat` does.
- `EventTime` and `Attendance`: for an in-person event, the venue's time first and the visitor's beside it only when
  its offset differs at that instant; an online event in the visitor's zone alone.
- `ReportedTimeZone`: the zone a browser reports, read as an IANA name only.
- `TimeZoneOffer`: the browser's zone offered to an account without one that has not declined, and given back to
  save only once the visitor accepts.
- `TimezoneDisplayException` and `InvalidTimeZone`.
- The Stimulus controllers `local-time`, which rewrites a time in the browser's zone with `Intl`, and
  `browser-time-zone`, which fills in the offer's form; their Node tests.
- The fuzz target `timezone-display-reported`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
