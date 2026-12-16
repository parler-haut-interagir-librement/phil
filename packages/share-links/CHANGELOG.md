# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/share-links` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-18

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
