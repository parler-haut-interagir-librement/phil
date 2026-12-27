# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/profile-editorial` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.5-alpha.

### Security

- Requires `phil/markup-bundle` 0.1.8-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/structured-data-bundle` 0.2.2-alpha, its latest security release; earlier versions are no longer
  accepted.

### Changed

- Accepts `phil/footnotes-sidenotes` 0.2, the minor version its main branch opens, as well as 0.1.

## 0.1.4-alpha - 2026-12-22

### Security

- Requires `phil/content-warnings-bundle` 0.2.3-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/markup-bundle` 0.1.7-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/structured-data-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.3-alpha - 2026-12-16

### Security

- Requires `phil/content-warnings-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/structured-data-bundle` 0.1.3-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/markup-bundle` 0.1.5-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/markup-bundle` 0.1.4-alpha, which no longer accepts the versions of `phil/markup` before its security
  fix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Changed

- It follows `phil/content-warnings-bundle` 0.2, the minor version published on 2026-12-01, instead of 0.1.

### Security

- Requires `phil/structured-data-bundle` 0.1.2-alpha, which no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-18

### Added

- The metapackage `phil/profile-editorial`, which installs the PHIL packages that publish editorial content in a
  Symfony application: `phil/markup-bundle` `^0.1`, `phil/citations` `^0.1`, `phil/footnotes-sidenotes` `^0.1`,
  `phil/content-warnings-bundle` `^0.1` and `phil/structured-data-bundle` `^0.1`.
- The documentation: what each member does and why it belongs to the profile, the files each member brings, the
  stability a PHIL alpha needs, registering the bundles without Flex, how the constraints move, and how to leave out
  one member by requiring the others directly.
- A functional test that boots a Symfony kernel with the bundles of every member registered.
