# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/custom-fields-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Fixed

- `values.html.twig` shows a section named by a number, `2026`, under its name, its values together: it was split under
  the headings `0` and `1`. An application that copied the template copies the fix too.

## 0.2.0-alpha - 2026-12-29

### Added

- `CustomFieldsType` follows the conditions of the fields, `Field::$shownWhen`: a hidden field never blocks the form,
  what is sent for it is ignored, and it keeps the value it had. Its row carries `data-shown-when` and
  `data-shown-when-values` for the script of the page.
- `FieldValues::validate()` takes the values the record had as its fourth argument, and `read()` and `shown()` leave the
  hidden fields out.

### Changed

- Requires `phil/custom-fields` 0.2, which brings the conditions.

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

## 0.1.0-alpha - 2026-11-29

### Added

- `Schema` and `Schemas`: the field set and kits of a kind of record, found by name among the sources and kept for
  the length of a request, forgotten by the kernel's reset; a name two sources give is refused (`UnknownSchema`,
  `ConflictingSchema`, `UnreadableSchema`, under `CustomFieldsBundleExceptionInterface`).
- `SchemaSourceInterface`, autoconfigured with the tag `phil_custom_fields.schema_source`, and `JsonFileSchemaSource`,
  the schemas of the configuration read from versioned JSON files within `max_definition_bytes`.
- `CustomFieldsType`: the edit form generated from a field set or a schema, one child per field the person may edit,
  of its Symfony type with the browser's bounds; values the form does not show and empty secrets keep their value, the
  library's validator checks the whole record and its violations are shown beside their fields; a valid submission
  gives the stored values or, with `output: record`, the `Record`, which a field set with secrets needs.
- The form theme `@PhilCustomFields/form/theme.html.twig`, fields grouped by section in fieldsets, added to TwigBundle's
  form themes.
- `FieldValues` and `ShownValue`: values checked, read back with their formulas — a value a changed definition refuses
  left out —, and the ones a person sees for an audience.
- `Exposures` and `SecurityPermissions`: restricted fields asked of Symfony Security, and the staff audience granted
  only to whoever holds `staff_permission`, `ROLE_ADMIN` by default.
- The Twig functions `custom_field_set()` and `custom_field_values()`, and the template
  `@PhilCustomFields/values.html.twig`, a description list per section.
- The command `phil:custom-fields:lint`, which reads every schema and builds its field set with each of its kits.
- The messages of the translation domain `phil_custom_fields`, in English and French.
- The configuration `phil_custom_fields`: `schemas`, `staff_permission`, `max_definition_bytes` and `max_related`.
- The benchmark of the values a page shows.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
