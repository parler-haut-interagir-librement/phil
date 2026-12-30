# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/digital-signage` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Fixed

- A screen whose language is written `fr_CA`, as Symfony writes a locale, had no clock and no live update: `Intl` takes
  `fr-CA` only. The controller now takes both, and `fr_CA.UTF-8`; a language it cannot read gives a clock in English.
- A clock that cannot be written no longer keeps the screen from subscribing to its updates.

## 0.2.0-alpha - 2026-12-29

### Added

- `ScreenWatch`: keeps when each screen last asked for its page, says which ones are responding, silent or never seen,
  and tells the team once when a screen has not asked for fifteen minutes, or the time you set. The application gives
  the store, `ScreenContacts`, and the channel, `ScreenAlerts`; `InMemoryScreenContacts` serves the tests.

## 0.1.3-alpha - 2026-12-26

### Fixed

- `MercureScreenUpdates::subscribeUrl()` subscribes with `match` on a Mercure 1.0 hub, the default of
  symfony/mercure 0.10, and with `topic` on a 0.x hub only. It always wrote `topic`, which a 1.0 hub does not take:
  the screens heard of a change only at their next reload.

### Security

- The document type of a Frab schedule written in UTF-16 or UTF-32 is refused too: it escaped the check, which looks
  for `<!DOCTYPE` in the bytes, and an entity of 100 KB named 5,000 times gave 500 MB of text.

## 0.1.2-alpha - 2026-12-22

### Changed

- The development requirements accept `phil/shifts` 0.4, the minor version its main branch opens, as well as 0.3.

### Fixed

- The look-ahead of the coverage, the next change of a screen and the duration of a talk last the time set around a
  change of time, when the clock runs in a timezone that has one: it was an hour off.

### Security

- Requires `phil/pwa-bundle` 0.1.5-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/shifts` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/pwa-bundle` 0.1.4-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- `FrabReader` reads a frab schedule, `schedule.xml` or `schedule.json`, into a `Programme` of rooms and talks: within
  8 MiB, 200 rooms, 5,000 events and 50 persons an event, a schedule out of bounds refused whole with
  `InvalidProgramme`, an XML document type refused before parsing; fuzz target `digital-signage-frab`.
- `NowAndNext` gives each room its talk under way and the next one.
- `Post`, `CoverageBoard` and `Coverage`: the posts under way and those to fill, critical first, within a look-ahead
  window; `RosterPosts` reads phil/shifts rosters as posts, with the names `VolunteerNames` allows.
- `Announcement` and `AnnouncementBoard`: messages by screen and time window, the urgent ones taking over a screen.
- `Screen`, its `Zone`s, and `ScreenComposer`, which makes a `Snapshot` from the sources the zones need, with its
  refresh time and its version.
- `ScreenPage` writes the page of a screen, every text escaped, its words in `ScreenTexts`; the Stimulus controller
  `phil--digital-signage--screen` reloads it when due or told, ticks the clock and shows when it was last updated
  while offline.
- `MercureScreenUpdates` and `ScreenBroadcaster` tell a screen only when its version changed, with no personal data
  in the update; `ScreenPrecache` adds the screens' pages to the precache list of phil/pwa-bundle.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
