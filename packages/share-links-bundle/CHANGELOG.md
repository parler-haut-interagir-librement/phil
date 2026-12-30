# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/share-links-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Security

- Requires `phil/share-links` 0.1.1, which checks the password of a link whole: before it, another password that
  differed only past the 72nd byte, or after a null byte, opened the link. The earlier version is no longer accepted.
  A link whose password is longer than 72 bytes no longer opens with it: create a new one, and revoke the old one.
- `DbalShareLinkStore` writes the alert and the revocation of a link each in one conditional `UPDATE`: an opening that
  reached the alert threshold no longer undoes a revocation made meanwhile. The tables do not change.

### Added

- `DbalShareLinkStore` renews the hash of a password at an opening with the right one, when its settings changed. It
  writes the hash alone, so a revocation made meanwhile stands. The tables do not change.

## 0.1.1-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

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
  kept sealed by `PasswordCookie` for the session of the browser. The password form carries the CSRF token
  `phil_share_links_password`, kept in the session; a post without it answers 403 before it counts as a try.
  `SharedPageHeaders` sends `noindex`, `no-referrer` and `no-store` on every response of the bundle's routes.
- Under `management`, the routes of `config/routes/manage.php`: `ManageController` lists the links of a resource with
  their state and visits, creates one with its expiry, password, subtree, alert threshold and readable prefix, shows
  its address once, and revokes one; behind the attribute `PHIL_SHARE_LINKS_MANAGE` and the CSRF token
  `phil_share_links_manage`.
- Under `subscriptions`, the routes of `config/routes/subscriptions.php`: a reader of a shared page subscribes to its
  changes with an email address, checked by `phil/email-address`, and confirms it from the email `SubscriptionMailer`
  sends (double opt-in, a link that works two days); `SubscriptionController` changes nothing on a GET, carries the
  CSRF token `phil_share_links_subscription` and counts the requests against the rate limiter
  `phil_share_links_subscription`, five an hour by link and client address and by link and email address.
  `Subscriptions::changed()` emails the confirmed readers of every link that shares a resource, or covers it, while the
  link opens; each email carries a one-click unsubscription (RFC 8058). The subscriptions are kept by
  `DbalSubscriptionStore` in `phil_share_link_subscriptions`, or in memory; the token of their emails as its keyed hash,
  and the token with the address of the link sealed by `SubscriptionSeal`.
- Tests that any readable prefix, or none, opens the same link, and that no prefix opens a link without its token.
- The fuzz target `share-links-bundle-cookie`.
- The templates under `templates/` and their catalogs in English and in French, `phil_share_links`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- The links of the emails of a subscription no longer take the host the request named, which its client chooses:
  `subscriptions.public_origin`, the canonical address of the site, gives their origin, so that a forged `Host` header
  cannot send the token of a confirmation, or the address of a shared page, to another site. Without it, they take the
  host of the request, which `framework.trusted_hosts` must then bound: in the `prod` environment, the bundle refuses
  to boot when the readers subscribe and neither is set. Requires `phil/url`, which reads the origin.
