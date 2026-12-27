# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/virtual-queue` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `Line::stepBack()`: a visitor who needs more time goes behind the next parties, as many as they ask, and keeps their
  ticket and its number, waiting or already called. `QueuePolicy::$maxStepsBack`, 1 by default, bounds how many times;
  `Ticket::$stepsBack` counts them.
- `DailyFigures` and `DayFigures`: for each day, the tickets served, missed and left, the share of no-shows and the
  waits as they were, with a CSV export. They name no ticket and no visitor.

### Changed

- `LineCodec` writes version 2 of a stored line, with the steps back, and still reads version 1. The versions of the
  package before this one do not read version 2: update every server before a line is saved.
- `Line::tickets()`, `withStatus()` and `restore()` follow the calling order, which is the order of the numbers but for
  the tickets that stepped back.

## 0.1.1-alpha - 2026-12-22

### Fixed

- A called visitor has the whole time set to come around a change of time, when the clock runs in a timezone that has
  one: it was an hour off.

## 0.1.0-alpha - 2026-11-29

### Added

- `QueuePolicy`: the rules of one line — capacity, party size, return window, requeues, service time, throughput
  window, reminders and boarding groups —, each setting checked against its range.
- `Ticket` and `TicketStatus`: one place in a line, waiting, called, served, missed or left, with its number, party,
  group and times, checked to hold together.
- `Line`: joining with `Refusal` reasons (closed, full, party size, duplicate), calls by seats in order or filling the
  gaps, calls out of turn, boarding groups opened one after the other, serving, leaving, a return window after which
  a called ticket is missed, requeues with the ticket's number, the place of a ticket and a version for saving.
- `Estimate` and `EstimateBasis`: the wait of a ticket, from the pace measured over the throughput window or from the
  configured service time, and the reminders due by position or by estimated wait.
- `TicketCode`: short random codes for following a ticket without an account, normalized when typed.
- `LineCodec`: a line as versioned JSON, decoded within a size and a depth limit.
- The exceptions `InvalidPolicy`, `InvalidInput`, `InvalidTransition`, `JoinRefused` and `InvalidEncoding`, under
  `VirtualQueueExceptionInterface`.
- The fuzz target of the codec, and the benchmark of a line of 5,000 tickets.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
