# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/share-links` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Security

- The password of a link is hashed and checked whole, by `NativePasswordHasher` of `symfony/password-hasher`, now
  required. bcrypt reads 72 bytes and stops at a null byte: another password that differed only past the 72nd byte, or
  that added a null byte and anything after it, opened the link.
- A password holds at most 4096 bytes: `create()` throws `InvalidShareLink` past them, and `open()` refuses a longer one
  without hashing it.
- An alert no longer undoes a revocation made while the opening that reaches the threshold was counted: the link was
  saved whole, as it was read, and opened again. The alert and the revocation are now each written on their own, that
  opening answers `Revoked`, and two openings at the threshold tell the owner once. **If you wrote your own
  `ShareLinkStore`, implement `Contract\MarksShareLinks` on it**: without it, the link is read again just before it is
  saved, which narrows the race without closing it.

The links already created open with the same password, except those whose password is longer than 72 bytes: their hash
does not tell it from another with the same beginning. Create a new link in their place, and revoke the old one, which
still opens with the first 72 bytes of its password.

### Added

- `Contract\MarksShareLinks`, which a `ShareLinkStore` may implement: `markAlerted()` and `markRevoked()`, each one
  conditional write. `InMemoryShareLinkStore` implements it.
- `Contract\RenewsPasswordHash`, which a `ShareLinkStore` may implement: an opening with the right password renews a hash
  made with other settings, and writes the hash alone, so a revocation made meanwhile stands. `InMemoryShareLinkStore`
  implements it; a store without it opens its links as before.
- `ShareLink::withPasswordHash()`.

### Changed

- `$passwordOptions` of `ShareLinks` reads only `cost`, whose default goes from that of PHP, 12, to that of Symfony, 13.

## 0.1.0-alpha - 2026-12-16

### Added

- `ShareLink`: a named link to a resource, or to its subtree with `includesDescendants`, keeping only the keyed hash of
  its token; an expiry, a password hash, an alert threshold and a revocation; revoked wins over expired.
- `ShareLinks`: `create()` gives the token once, expires the link after 30 days unless given a date or
  `neverExpires`, and refuses where sharing is turned off; `open()` checks the token, the revocation, the expiry, the
  password, the policy and the scope, in that order, and counts the visit; `revoke()` keeps the first revocation;
  `linksFor()` and `visits()` for the page that manages the links.
- `TokenHasher`: 32 random bytes in base64url, a well-formed token told apart before any lookup, and an HMAC-SHA256
  bound to opening a link.
- Visits counted in total and by distinct visitors of each UTC day, from a fingerprint under a daily salt; no address
  kept. The owner told once past the alert threshold.
- `SharedResource`, `IssuedLink`, `Opening`, `Refusal`, `ShareLinkStatus`, `Visitor`, `VisitCount` and
  `ResponseHeaders` (`noindex`, `no-referrer`, `no-store`).
- `Contract\ShareLinkStore`, `Contract\VisitStore`, `Contract\DailySalts`, `Contract\Hierarchy`,
  `Contract\SharingPolicy`, `Contract\ThresholdListener`; `InMemoryShareLinkStore`, `InMemoryVisitStore`,
  `InMemoryDailySalts`, `NoHierarchy` and `SharingAllowed`.
- `ShareLinksException`, `InvalidShareLink` and `SharingRefused`.
- The fuzz target `share-links-tokens`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
