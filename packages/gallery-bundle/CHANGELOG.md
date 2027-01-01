# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/gallery-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

**When upgrading**: close the links left open by the accounts already erased, once. See [Upgrading from
0.3.0](doc/installation.md#upgrading-from-030). There is no migration.

### Security

- The erasure of a member revokes the share links of their albums: a private album handed to the stand-in stayed open to
  whoever held its link.

### Changed

- The development requirements accept `phil/calendar-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.
- Accepts `phil/media-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

### Fixed

- The export of a member gives the alternative text shown with each photo, its medium's when it has none of its own: it
  was empty.
- A photo without an offset, taken in the hour a change of time repeats, is dated at the first of the two in every time
  zone: in Paris or London it was the second. The dates already kept do not change.

## 0.3.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).
On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, the export of `ann` no longer gives the albums and the photos of `Ann`, her erasure no longer
  deletes them, and the page of the event `con-1` no longer shows the albums of `Con-1`: these columns set no collation,
  so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- Refuses `phil/moderation-bundle` before 0.6.0-alpha when installed, where MySQL let a member out of the sandbox with
  another; earlier versions are no longer accepted.
- Refuses `phil/calendar-bundle` before 0.5.0-alpha when installed, where MySQL let a member read and erase the calendar
  of another; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-26

### Added

- With `phil/privacy-bundle` 0.6.4 or later installed, `GalleryPrivacy` joins the requests of a person: the export of
  their albums and of the photos they contributed, and their erasure. `GalleryMaintenance::export()` gives the same data
  to an application without it.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Security

- Requires `phil/media-bundle` 0.8.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-22

### Changed

- The development requirements take `phil/calendar-bundle` 0.4, the minor version released with it, and no earlier one.
- The development requirements take `phil/moderation-bundle` 0.5, the minor version released with it, and no earlier
  one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.
- Requires `phil/media-bundle` 0.7.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-16

### Changed

- The requirements accept `phil/media-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- The development requirements take `phil/calendar-bundle` 0.3, the minor version published on 2026-12-15, and no
  earlier one.

### Security

- Requires `phil/media-bundle` 0.6.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- `Album`: its title and description, its owner, its visibility (`public`, `members`, `private`), the event of the
  calendar it shows, who adds to it (`closed`, `members`, `participants`), its smart rule, its cover, and its share
  secret, kept as its SHA-256.
- `Photo`: a medium of phil/media-bundle at a place in its album, kept in a column of type `phil_media`; its caption,
  its alternative text, the instant it was taken, its contributor and its status (`pending`, `published`, `hidden`).
  Nothing is shown without an alternative text, the photo's or its medium's.
- `SmartRule`: the tags every photo has, the categories one of which it is in, and a period, both ends included.
- `Galleries`: albums created, revised, restricted, linked to an event, opened to contributions, made smart and
  removed; photos added, described, moved, approved, hidden and removed; the cover; a share link of 256 random bits,
  shown once, that a new one revokes.
- `Contributions`: the photos of any member who sees an album, or of the participants of its event, each held for
  approval; at most `max_pending` waiting per member and album.
- `GalleryPages`: the albums listed to a viewer, those of an event, one album's photos, by its share link too, and the
  contributions waiting; a smart album gathers only from the plain albums the viewer would see listed.
- `AlbumPage` and `PhotoView`.
- `CaptureDate`: the instant a photo was taken, from `DateTimeOriginal` and `OffsetTimeOriginal` of its EXIF.
- `GalleryMaintenance`: the erasure of an account; waiting contributions removed, others unnamed, albums to the
  stand-in.
- `GalleryRepository`, with `DoctrineGalleryRepository` and `InMemoryGalleryRepository`.
- `GalleryPolicy` and `ConfiguredGalleryPolicy`; `EventParticipants` and `CalendarEventParticipants`, from the
  attendances of phil/calendar-bundle; `PhotoTerms` and `TaxonomyPhotoTerms`, from phil/taxonomy-bundle;
  `ContributionScreen` and `ModeratedContributions`, with `GalleryModerationTarget`, for phil/moderation-bundle.
- `gallery_images()`, the images of the `Gallery` recipe of phil/ux-kit.
- The Stimulus controller `gallery-viewer`: the arrow keys, Home, End and a swipe turn from one enlarged photo to the
  next, in reading order, and the announcer says which photo is shown; tests under Node.
- `GalleryException`, `InvalidGallery`, `AlbumNotFound`, `PhotoNotFound`, `AccessDenied` and `ContributionRefused`.
- The configuration `store`, `entity_manager`, `policy`, `editors`, `members_create_albums`, `max_photos`,
  `max_pending`, `participants`, `calendar_member_kind`, `moderation` and `stand_in`.
- The fuzz target `gallery-smart-rule`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
