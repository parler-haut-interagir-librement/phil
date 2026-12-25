# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/phone` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Changed

- The numbering plans are those of libphonenumber v9.0.44: 22 countries change, among them Benin, whose eight-digit
  numbers are no longer valid, and Ecuador, whose mobile numbers in 930 to 932 now are.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- `MetadataImporter` refuses metadata that is XML but holds no territory, with `InvalidMetadata`: it removed every
  numbering plan. The plans already imported stay, with their release in `data/VERSION`.

## 0.1.2-alpha - 2026-11-25

### Added

- `InvalidPhoneNumber::$input`, the input cut to 100 characters, and `InvalidPhoneNumber::SHOWN_LENGTH`.

### Security

- The messages of `InvalidPhoneNumber` held the text typed, most often the real number: a message that reached a log
  kept personal data there. They name the reason only; a region with no plan is still named.

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhoneNumber`, `PhoneNumberType`, `PhoneFormat`; `PhoneException`, `InvalidPhoneNumber` and `InvalidMetadata`.
  `PhoneNumber::region()` and `type()` find the region and the type in one pass, kept while the number lives.
  `PhoneNumber::parse()` refuses an input longer than `PhoneNumber::MAX_INPUT`, 100 characters, before any pattern
  runs on it, so that its time stays bounded whatever is sent.
- `Metadata\Territory`, `NumberDesc`, `NumberFormat` and `Territories`. `Territories` builds the sorted list of
  countries once a process and finds a country in it by key; `NumberDesc` builds its pattern once.
- The numbering plans of libphonenumber v9.0.42 in `data/`, each file opening with `declare(strict_types=1);`, with
  `NOTICE` and the Apache License 2.0.
- `Metadata\MetadataImporter` with `bin/import-metadata.php`. `MetadataImporter::import()` reads every territory
  before anything is written, renames each file over the old one, and removes the dropped plans last, so a failed
  import leaves every plan whole, the old one or the new one. A file that cannot be written is an
  `InvalidMetadata::unwritable()`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
