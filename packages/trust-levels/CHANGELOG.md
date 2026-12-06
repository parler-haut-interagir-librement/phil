# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/trust-levels` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Fixed

- The documentation sends to `phil/trust-levels-bundle` for the adapter of `TrustedHiders` and for the Symfony bundle,
  instead of showing how to write the adapter and announcing the bundle as not written: the README,
  [Privileges](doc/privileges.md) and [Extension points](doc/extension-points.md).

## 0.1.0-alpha - 2026-12-02

### Added

- `TrustLevels`: the level of a member, stored or the entry level; `allows()` and `require()` of a privilege, a
  privilege the ladder does not name allowed to nobody; `isNewcomer()`; `evaluate()`, which climbs several levels at
  once, keeps a level no longer kept for its grace, then falls to the highest level kept; `grant()` as a floor,
  `restrict()` as a ceiling applied at once, `release()`, each with who, why and when; a level or a pin the ladder no
  longer has read as the entry level or no pin.
- `TrustLadder`: 1 to 16 named levels from the entry level up, 64 privileges at the most, a newcomer period of three
  days and a grace of thirty by default; `default()` for a community, `fromArray()` for a YAML or JSON configuration,
  strict and bounded; `Level`, with requirements to reach it and lower ones to keep it, its own grace, or granted by
  hand only; `Requirement` and `RequirementKind` on counts of acts and the age of the account; `Activity`, 64 metrics
  at the most; `Duration`, ISO 8601 up to ten years; `Privilege`, the names of the default ladder.
- `TrustState`, `Pin`, `PinKind`, `TrustChange`, with the privileges opened and closed, and `ChangeReason`;
  `Event\TrustLevelChanged`, dispatched after a change is saved.
- `Pseudonyms`: a handle per context and member, drawn from an HMAC-SHA-256 under a key of 32 bytes at least, for the
  members whose level opens `pseudonym` or another privilege; recorded once, `Event\PseudonymAssumed`; `unmask()` by a
  moderator with a reason, `Event\PseudonymUnmasked`; `Pseudonym` and `PseudonymRecord`.
- `Contract\TrustStoreInterface`, `InMemoryTrustStore`, `Contract\PseudonymStoreInterface` and
  `InMemoryPseudonymStore`.
- `Identifier`, for members, names, contexts and reasons; `Exception\TrustLevelsExceptionInterface`,
  `InvalidTrustLevel`, `InvalidTrustLadder`, `PrivilegeMissing` and `UnknownPseudonym`.
- The fuzz target `trust-ladder` and the benchmark `TrustLevelsBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
