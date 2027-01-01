# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/classifieds-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Changed

- The development requirements accept `phil/calendar-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.
- Accepts `phil/media-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

## 0.1.1-alpha - 2026-12-29

### Security

- Refuses `phil/calendar-bundle` before 0.5.0-alpha when installed, where MySQL let a member read and erase the calendar
  of another; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-26

### Added

- Classified ads on `phil/listings`: drafts, publication for 30 days, edits for 24 hours, extension, relaunch and closing
  as sold, given, swapped or withdrawn.
- Categories in the configuration, each with its own fields, a minimum age, and a warning that links to the official list
  of recalls.
- Prices as an amount of `phil/money`, free, to swap or not stated.
- Photos kept by `phil/media-bundle`, each with a text that says what it shows, served without the metadata of the file.
- Handover at an event of `phil/calendar-bundle`, with the hours when the author is there.
- Public places the site proposes for the handover, neutral meeting zones included; an ad names up to five.
- Responses the author accepts or declines; the exact place shown to accepted members only.
- A search by category, field, price, area, event and words, without the ads of blocked or suspended members.
- Moderation before or after publication, and reports that hide an ad.
- The commands `phil:classifieds:sweep` and `phil:classifieds:purge`.
- The schema.org `Product` and `Offer` of an ad.
- Access and erasure requests of `phil/privacy-bundle`.
- Accessible templates and messages in English and in French, with a reminder of the common frauds; `classified_covers()`
  reads the photos of a whole list at once.
- Events for every message the application sends to members.
- A Flex recipe, which leaves the bundle off until the application gives the blocks and the ages of its members.
