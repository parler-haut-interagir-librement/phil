# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/money` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `Currency::ofNumericCode()`: the currency of a three-digit ISO 4217 numeric code, as a payment terminal or a bank
  file writes it (`124` for `CAD`); a code reassigned to the successor of a former currency names the one in use today.
- `InvalidCurrencyCode`, thrown for a numeric code that is not three digits, apart from `UnknownCurrency`, thrown for
  three digits no currency has.

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- `Currency`: an ISO 4217 code the Unicode CLDR data knows, with its fraction digits, localized name and symbol; one
  instance per code, looked up in the CLDR data once per process.
- `Money`: integer minor units with a currency; `of()`, `zero()`, `ofDecimal()`, `sum()`, `toDecimal()`, `add()`,
  `subtract()`, `negate()`, `abs()`, `multiply()`, `compare()`, `isGreaterThan()`, `isLessThan()`, `equals()` and the
  sign tests; `allocate()` by ratios, by largest remainder, and `split()` into equal parts, neither losing a unit; a
  symmetric integer range, overflows refused.
- `MoneyException`, implemented by `UnknownCurrency`, `InvalidAmount` and `CurrencyMismatch`.
- `SchemaOrg`: the schema.org form of the library's value, to embed in JSON-LD.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
