# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/share-links-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilShareLinksBundle` and its configuration `phil_share_links`: `ShareLinks` of `phil/share-links` with the
  `secret` of the tokens, the default `lifetime` in days, the application's `hierarchy` and `policy`, and its alert
  dispatched as `ShareLinkThresholdReached` by `DispatchingThresholdListener`.
- The stores in Doctrine DBAL, `DbalShareLinkStore`, `DbalVisitStore` and `DbalDailySalts`, on the tables of
  `ShareLinkTables`, and `ShareLinksSchemaListener` for the migrations; or the stores in memory, with `store: memory`.
  The salt of a day is drawn once for every server, and the salts of the days before are deleted.
- Under `pages`, the routes of `config/routes.php`: `ShareController` opens a link, or a resource below it, and hands
  it to the application's `Application\Port\SharedPages`; an unknown link, one outside its scope and one whose sharing
  is turned off answer the same 404, a revoked or expired one a 410. `LinkAddress` reads the optional readable prefix
  before the token. A protected link shows its password form; the password is counted against the rate limiter
  `phil_share_links_password` the bundle defines in FrameworkBundle, five tries in 15 minutes by link and address, then
  kept sealed by `PasswordCookie` for the session of the browser. `SharedPageHeaders` sends `noindex`, `no-referrer`
  and `no-store` on every response of the bundle's routes.
- Under `management`, the routes of `config/routes/manage.php`: `ManageController` lists the links of a resource with
  their state and visits, creates one with its expiry, password, subtree, alert threshold and readable prefix, shows
  its address once, and revokes one; behind the attribute `PHIL_SHARE_LINKS_MANAGE` and the CSRF token
  `phil_share_links_manage`.
- The fuzz target `share-links-bundle-cookie`.
- The templates under `templates/` and their catalogs in English and in French, `phil_share_links`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
