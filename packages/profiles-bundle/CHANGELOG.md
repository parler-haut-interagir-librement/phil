# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/profiles-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Added

- The Twig templates `@PhilProfiles/profile.html.twig` and `directory.html.twig`, with a layout of their own and
  their English and French messages in the `phil_profiles` domain: only verified links are marked `rel="me"`, the owner
  sees who each field shows to, field labels come from the application's `phil_profiles_fields` domain, and the
  schema.org `Person` is encoded so that no member's text closes its script element.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-02

### Added

- A profile per member: the name they go by, pronouns in a part of their own, a plain-text bio and up to ten links,
  each part with its audience — `public`, `members` or `only_me` — and the page with its own; a part is shown when
  both admit the viewer.
- Fields the application declares in `fields`: a line, a text, a web address read by `phil/url` or a choice, each
  with its bound, whether the directory filters on it and the audience a value gets by default; fifty at most.
- `ProfilePages::view()`: the page as a viewer sees it — a visitor, a member, its owner or a moderator, who opens any
  page but never reads a part kept to its owner.
- A profile kept from a viewer beyond its audience through `ProfileAccessInterface`: by the blocks of
  `phil/user-blocks` with `user_blocks`, or by the application's own rule.
- `ProfilePages::directory()`: the profiles their members list, by name, filtered on up to five filterable fields
  compared without case, only through values the viewer sees.
- `ProfilePages::personJsonLd()`: the schema.org `Person` of a public page, with its public bio and its public links
  found to link back.
- Link verification by `rel="me"` with `LinkVerifier`, enabled by `link_verification`: the linked page is fetched
  through Symfony's HTTP client kept off private networks, read up to 512 KiB, its HTML parsed as a browser does; a
  link no longer linking back loses its mark. The reader of `rel="me"` links has a fuzz target.
- The names a member went by, kept on each rename up to `name_history` and read by a moderator only.
- `Profiles::erase()`: the profile, its fields and its history of names removed.
- Doctrine and memory stores, with the Doctrine attribute mapping added to the ORM: `phil_profiles_profile`,
  `phil_profiles_field` and `phil_profiles_name_change`.
- PSR-14 events with identifiers only: `ProfileCreated`, `ProfileUpdated`, `DisplayNameChanged`, `ProfileErased`.
- A benchmark of the page with fifty fields, a page of the directory among 2,000 profiles, and the reading of a page
  of 512 KiB.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
