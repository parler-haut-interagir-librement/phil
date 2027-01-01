# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/custom-fields` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- The documentation warns that formulas compute in floating-point numbers, and may round an amount of money to the wrong
  cent. See [Values](doc/formulas.md#values).

## 0.2.0-alpha - 2026-12-29

### Added

- `Field::$shownWhen`, a `Condition`, shows a field only when another field has one of the values given. A hidden field
  is not read: what is entered for it is ignored, it is never missing and its value is `null`. `Record::isShown()` and
  `Validation::$hidden` tell which fields are hidden. A condition that depends on itself, that waits for a value the
  other field refuses or that would reveal a field to people who may not see it is refused when the field set is built.
- `Validator::validate()` takes the values the record had as its fourth argument: a hidden field keeps its own in
  `Record::stored()` and `Record::secrets()`. Without them, the value of a hidden field is left out.
- `Field::$removedIn` marks a field as deprecated, with the version of the application that removes it;
  `Field::isDeprecated()` and `FieldSet::deprecated()` find the fields whose values are to be moved.
- `FieldSet::optional()` gives the same set with no field required, to read back a record whose definition asks for more
  than it holds; `Field::optional()` does so for one field.

### Changed

- `JsonCodec` writes `removedIn` and `shownWhen` only for the fields that have them: the definitions stored by 0.1 are
  read, and 0.1 reads those that use neither.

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
