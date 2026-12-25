# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ux-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Changed

- The documentation of the form theme says what loses the CSRF token of a form or hides its refusal, and the tests hold
  that the theme keeps a stateless token as Symfony writes it.
- Requires `phil/ux-css` 0.9, the minor version released with it, and no earlier one.
- **Break.** The form theme writes a `data-slot`, without a class: `field`, `field-set`, `field-label`, `field-legend`,
  `field-description` and `field-error` replace the classes `isField…`, which `phil/ux-css` 0.9 no longer has. The styles
  of an application that read these classes read the `data-slot` instead; `isDanger` and `isRadioGroup` stay.

## 0.1.4-alpha - 2026-12-22

### Changed

- Requires `phil/ux-css` 0.8, the minor version released with it, and no earlier one.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.3-alpha - 2026-12-16

### Security

- Requires `symfony/form` and `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form`
  `CVE-2026-151734` and `CVE-2026-149616`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`.

## 0.1.2-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`twig/twig` 3.31).

### Fixed

- `phil/ux-css` 0.6 is accepted beside 0.5: the package would not install beside the version published on 2026-11-21.

## 0.1.0-alpha - 2026-11-12

### Added

- `PhilUxBundle`, extension alias `phil_ux`.
- The PHIL UX form theme `@PhilUx/form/phil_ux_layout.html.twig`: Symfony's div layout with its rows written as the
  fields of the PHIL UX kit (`isField`, `isFieldSet` and its legend for compound fields, `isFieldDescription`,
  `isFieldError`, `isRadioGroup`), prepended to `twig.form_themes` so that every form renders with it and the
  application's themes win; `phil_ux.form_theme: false` turns it off.
- The `dist/` directory of phil/ux-css mapped as `phil-ux/` with AssetMapper, served as `phil-ux/phil-ux.css`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
