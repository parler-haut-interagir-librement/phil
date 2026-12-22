# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/user-blocks` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Fixed

- A filter lasts the time set around a change of time, when the clock runs in a timezone that has one: it was an hour
  off.

## 0.1.0-alpha - 2026-12-02

### Added

- `UserBlocks`: `mute()`, `ignore()` and `block()` a member, each measure holding the one before it; `restrict()` a
  member, a group or a domain, a group or a domain muted or ignored, never blocked; for good or until a moment after
  now; never oneself; 10 000 restrictions per member at most; `lift()`, `restrictionOn()` and `restrictionsOf()`, the
  ended measures no longer read.
- `canInteract()`: a block, by either member, refuses every interaction, both ways; an ignore refuses the ignored
  member's direct messages.
- `recipientsToNotify()` and `notifies()`: the recipients who mute, ignore or block the author, the group or a domain,
  those whose hiding filter of the notifications matches, and those the author blocks, left out; three reads of the
  store for up to 1 000 recipients.
- Keyword filters: `addFilter()`, `updateFilter()`, `removeFilter()` and `filtersOf()`, 50 per member at most;
  `FilterDefinition`, 1 to 30 `Keyword`s matched without regard to case, as whole words or anywhere, in the contexts of
  `Context`, warning or hiding by `FilterAction`, for good or from 5 minutes to about 10 years; `fromArray()` strict and
  bounded, `toArray()`; `KeywordFilter`, its keywords compiled once into one quoted regular expression.
- `ViewerFilter`, from `viewerFilter()`: a member's measures and filters compiled once per request; `decide()` gives a
  `Verdict` — shown, behind warnings naming the filters, or hidden with `HiddenBecause` —, the viewer's own content
  always shown; `notifies()`.
- `Target`, `TargetKind`, a domain counting for every host under it, `domainOf()` for an address read by `phil/url`;
  `Restriction`, `RestrictionLevel`, `Interaction`, `Content`, `Visibility`.
- `forgetMember()` for an erased account; `purgeExpired()` for a scheduled task.
- `Event\RestrictionAdded` and `Event\RestrictionLifted`, with identifiers only.
- `Contract\UserBlocksStoreInterface` and `InMemoryUserBlocksStore`.
- `Identifier`, for members, groups and domains; `Exception\UserBlocksExceptionInterface`, `InvalidUserBlock`,
  `SelfRestrictionRefused` and `RestrictionLimitReached`.
- The fuzz target `filter-definition` and the benchmark `UserBlocksBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
