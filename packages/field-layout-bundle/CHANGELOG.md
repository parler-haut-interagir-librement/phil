# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/field-layout-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The ids of the tabs, tips and warnings no longer meet those of the fields: a tab named as a field took its id, and a
  click on the label no longer reached the field. They are now `<form>-tab-<name>`, `<field>-tip` and `<field>-warning`.
  A style sheet, a script or a link that names the former ids changes with them; the data attributes stay.
- `phil:field-layout:lint` warns when a field is named as the help or an error of another, such as `title_help`.

## 0.1.2-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.1-alpha - 2026-12-16

### Security

- Requires `symfony/form` and `symfony/security-core` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form`
  `CVE-2026-151734` and `CVE-2026-149616`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.

## 0.1.0-alpha - 2026-12-08

### Added

- `PhilFieldLayoutBundle` and its configuration `phil_field_layout`: `layouts` of YAML or JSON files and of classes
  declared by attributes, `permissions` granted by Symfony Security, the `cache` pool of the decoded files and
  `max_definition_bytes`.
- `Layouts`, every layout of every source by name, kept for a request and forgotten by `kernel.reset`; the sources
  `FileLayoutSource`, with the cache of the decoded definitions under their path, size and modification time, and
  `ClassLayoutSource`; `LayoutSourceInterface` for the application's own sources.
- `FieldLayoutType`: one child per placement named by its handle, the label, instructions, tip and warning of its
  placement, the layout judged on the server before any child reads the request — a hidden placement neither read,
  validated nor written unless always saved, a read-only one keeping its stored value, a handle left out keeping its
  value except a checkbox and a multiple choice — with the values read as the browser reads them.
- The context variables of `LayoutContext`: the form's `context` option, then the permissions and the providers of
  `ContextProviderInterface`, then `null`, each a scalar, `null` or a list of them.
- `BrowserRules`: the conditions as the steps of the logic controller of `phil/form-logic`, editability as the computed
  variables `@editable:<handle>`, the context written in.
- The form theme: tabs as fieldsets, rows of quarters, tips and warnings described with the widget, read-only widgets
  marked `readonly` and `aria-readonly`.
- The lock controller `phil--field-layout-bundle--lock`: read-only placements locked with their stored value as the
  form is filled.
- `phil:field-layout:lint`, which checks every layout of every source.
- A benchmark of the edit page's paths and the fuzz target `layout-file`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
