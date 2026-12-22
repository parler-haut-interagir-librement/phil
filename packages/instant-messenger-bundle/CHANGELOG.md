# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/instant-messenger-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.5-alpha.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-18

### Changed

- Accepts `phil/enums` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.3-alpha - 2026-12-16

### Security

- Requires `symfony/form` and `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form`
  `CVE-2026-151734` and `CVE-2026-149616`; `symfony/validator` `CVE-2026-151738` (high).

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/instant-messenger` 0.1.2-alpha, which no longer copies a refused handle into its messages; earlier
  versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Changed

- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Security

- Requires `phil/instant-messenger` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-11

### Added

- `AcceptedMessengers`.
- `PhilInstantMessengerBundle`, extension alias `phil_instant_messenger`.
- `HandleType` and `HandleTransformer`, which shows a handle as people read it only when its service reads that text
  back to the same handle, and its canonical form otherwise, so an edit form submitted unchanged always validates;
  `HandleOfType`, whose `@param` names the `EnumSet` it accepts, and its validator.
- `MessengerExtension`.
- The messages in English and French, in `translations/`.
- The documentation in `doc/`, one file per topic, indexed by the README; the storage example of
  `doc/forms-and-validation.md` takes the handle back with `Handle::fromCanonical()`, so a phone number the numbering
  plans do not know does not stop the entity from loading.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
