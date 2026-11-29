# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/custom-fields` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-11-29

### Added

- `Field`: a custom field of nine types (`FieldType`) — text, long text, integer, decimal, boolean, date, choice,
  multiple choice and formula —, with its label, required flag, default, choices, bounds, scale and section, all
  checked when it is built.
- `FieldSet`: the fields of one kind of record and its relations (`Relation`); each formula is checked against it —
  fields that exist and that a formula reads, no cycle, no value shown to people who may not see it — and the formulas
  are put in the order they are computed.
- `Kit` and `Kits`: named groups of fields applied automatically to the records of the categories they name, or on
  request; `Kits::fieldSet()` builds the field set of one record and refuses a key brought twice, naming the kit.
- `Formula`: a bounded formula language over numbers and booleans — arithmetic, comparisons, `and`, `or`, `not`, `if`,
  `min`, `max`, `abs`, `floor`, `ceil`, `round`, `coalesce` and the aggregates `sum`, `avg`, `min`, `max` and `count`
  of related records —, at most 1,024 bytes, 256 nodes and 32 levels; `InvalidFormula` gives the offset of a parse
  error.
- `Validator`, `Validation`, `Violation` and `ViolationCode`: the entered values read as their types (decimals as
  exact strings, dates as `YYYY-MM-DD`), defaults, required and unknown keys, every violation reported, formulas
  computed from the record and its related records; nothing kept between calls.
- `Record`: the checked values, with `stored()` for a JSON column, `secrets()` for an encrypted store and
  `forFormulas()`.
- `Visibility`, `Audience`, `Exposure` and `PermissionCheckerInterface`: public, internal, restricted and secret
  fields, the fields and values one person sees and edits.
- `JsonCodec`: field sets and kits as versioned JSON, decoded within a size and a depth limit.
- The exceptions `InvalidDefinition`, `InvalidFormula`, `InvalidInput` and `InvalidEncoding`, under
  `CustomFieldsExceptionInterface`.
- The fuzz targets of the formula parser and of the codec, and the benchmark of validation and decoding.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
