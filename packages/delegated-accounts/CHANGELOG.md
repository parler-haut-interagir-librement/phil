# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/delegated-accounts` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-15

### Added

- `Delegation`: one account acting for another, with exact rights, from a start until an end, with no end, or with an
  end its source did not give, which never holds; half-open; an account never acts for itself.
- `DelegationKind` (`Guardian`, `Assistant`) and `DelegationStatus` (`Upcoming`, `Active`, `Expired`, `Revoked`,
  `EndUnknown`).
- `DelegatedAccounts`: `grant()` refuses a right the grantor lacks and names it, and withholds `payment` and
  `account.erase` unless asked; `revoke()`; `may()` checks an exact right, within the delegation's context;
  `rightsOf()`; `allows()` and `actingFor()`, the two questions of the `act` claim; `switchTo()`, `actingAs()` and
  `switchBack()`, each link of the chain checked on every call, up to 5 links; a guardian acts only for a minor, and
  `handOver()` ends their delegations the day the child comes of age; `endingDuring()` lists the delegations that stop
  during a shift, `history()` those that ended.
- `Rights`: lowercase dotted names, the rights a grantor lacks, patterns with `*` for display only.
- `ActingChain`, `Contract\DelegationStore`, `Contract\ActingStore`, `Contract\Minors`, `Contract\SwitchListener`,
  `InMemoryDelegationStore`, `InMemoryActingStore` and `NoMinors`.
- `DelegatedAccountsException`, `InvalidDelegation`, `DelegationRefused` and `SwitchRefused`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
