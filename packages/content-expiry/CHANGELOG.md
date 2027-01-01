# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-expiry` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- The development requirements accept `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

### Security

- Requires `phil/content-bundle` 0.7.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-29

### Added

- `ExpiryRule` and `ExpiryRules`: per kind of content, the age readers are told, the delay between two verifications,
  the life of a content and the action at its date.
- `Freshness`: the status of a content — under embargo, expired, not verified, to verify soon, old or up to date — and
  its age.
- `Reviews`: a reviewer per content and language, and verifications that attest the version read, one language at a
  time.
- `Reminders`: `ReviewReminder` before a verification lapses, then once it has, each sent once; one
  that fails five times, or the number you give, is given up on, and the panel of the reviewer says so.
- `ExpiryPlanner`: an embargo, and an expiry date with an action of its own. `ExpiryAccess` is asked about the very
  operation, action and target, so that a date publishes or deletes nothing for someone who may not.
- `Visibility`: whether the dates of a content let the public read it, and a preview just before and at each date.
- `Expiration`, `MarkExpired`, `UnpublishContent`, `MoveToSection`, `ApplyTransition`, `TrashContent` and the
  `ExpiryAction` port.
- `MissedDates`: an expiry the schedule gave up on is planned again each day, with its reason and an `ExpiryBlocked`
  event to warn the team; so is the publication of an embargo that was brought forward, made late
  with a `PublicationMissed` event when the embargo is over. The reason never carries the message of an unexpected error,
  which goes to the log.
- `RemoveExpiryOnRestore`: a content restored from the trash loses its expiry date, and the panel of the dates says so.
- `ExpiryTransitionHandler` and `SchedulerExpirySchedule`, on `phil/scheduled-transitions-bundle`: a transition planned
  for a deleted content is closed with its reason.
- `EmbargoGuard`: a content its dates hide cannot be published, by a schedule or by hand.
- `TrackPublishedContent`, `AuditExpiry` and the `phil:content-expiry:run` command.
- `PersonalData`: the export and the erasure of what is kept of a person.
- `DbalExpiryStore` and `InMemoryExpiryStore`.
- Twig templates drawn with the recipes of `phil/ux-kit-bundle`, which work without JavaScript, and texts in English and
  French.
- The documentation in `doc/`, with its French mirror.
