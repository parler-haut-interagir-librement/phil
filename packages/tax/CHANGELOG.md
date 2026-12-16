# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/tax` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.2-alpha - 2026-12-16

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.1.1-alpha - 2026-12-11

### Added

- `TaxExemption`: an exemption verified on a proof — a reseller's registration numbers, a certificate —, the codes it
  lifts, for the number verified only (`isFor()`, spaces and case aside), from a date until another excluded
  (`holdsOn()`); `remaining()` drops the exempted rates from a sale made while it holds. `InvalidExemption` refuses a
  number no proof bears, no code, or a period that ends when it begins.

## 0.1.0-alpha - 2026-11-11

### Added

- `TaxRate`: a code and a share in parts per million; `of()`, `ofPercent()`, `percent()`, `equals()`, and `taxOn()`
  rounding half away from zero in integer arithmetic.
- `TaxLine`, computed or reported, and `reversed()`.
- `TaxBreakdown`: lines on one base, each rate code once; `line()`, `totalTax()`, `totalWithTax()`, `reversed()`.
- `MultiRateTaxCalculator`: every rate on the same base, one line each; `extract()`, the taxes included in a price,
  and the base they leave.
- `TaxException`, implemented by `InvalidTaxRate`, `InvalidBreakdown` and `UntaxableBase`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
