# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/natural-dates` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Fixed

- A reading to the minute ends one minute after it starts around a change of time, when the clock runs in a timezone
  that has one: it was an hour off.

## 0.1.0-alpha - 2026-12-16

### Added

- `DateReader`: a text of at most 200 characters read from a `ReadingContext`, its reference moment, timezone,
  language tag and `Preference` for an incomplete date; it reads no clock.
- French and English (`Language\French`, `Language\English`): weekdays, months and their abbreviations, numbers in
  words, ISO 8601 dates, times on 24 hours or with a.m. and p.m., parts of the day, seasons, "next", "last" and "this",
  offsets ("dans 3 jours", "two weeks ago"), the start, middle and end of a month, the week of a day, and intervals
  ("du 14 au 16 novembre", "from 9 am to noon", "samedi de 22 h à 2 h").
- `Reading`: the start, the exclusive end and the `Precision` of the text; an imprecise date stays a period, narrowed
  by `withDay()` and `withTime()` to the day or the time the person chooses within it.
- The question that says a reading back, "Samedi 14 novembre, 19 h 00 ?", with the year only when it is not the
  reference's.
- `Reading::fingerprint()` and `Reading::confirm()`: the reading saved only once the person confirmed the very reading
  shown; `ConfirmedDate`, stored with `toArray()` and read back strictly with `fromArray()`.
- `Language` and `Word`: another language passed to `DateReader` by the application.
- `UnreadableDate` and `Problem`: a text refused with its reason and the word at fault; `ImpreciseDate`,
  `InvalidChoice`, `StaleConfirmation`, `InvalidStoredDate`, `UnsupportedLanguage` and `InvalidLanguage`, all
  `NaturalDatesException`.
- The fuzz target `read`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
