# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/guardian-consent-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

**When upgrading**: run the migration that the next `doctrine:migrations:diff` writes, which adds `handover_tried_at` to
`phil_guardian_consent_minor`, before the new code. See [Upgrading from 0.2](doc/installation.md#upgrading-from-02).

### Added

- `notice.url` accepts `{version}`, replaced by the version shown.

### Changed

- **Breaking:** requires `phil/guardian-consent` 0.2, whose `Notifier::sendHandoverNotice()` returns whether a message
  left and whose `MinorStore` gains two methods: a notifier or a store of the application's own follows them.
- `phil:guardian-consent:sweep` counts the members without an address, and ends in failure when a notice failed, naming
  the member and the class of the error.
- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.
- The page of a link that opens nothing says that a later answer may have replaced it: a refusal now closes the older
  links that ask the same feature.

### Fixed

- The handover notice is recorded once it has left, no longer before. A notice that fails is tried again by the next
  sweep, and no longer stops the others.
- A member without an address is no longer counted as told; the notice leaves when they have one.
- A member who has already confirmed their choices is no longer asked to confirm them by the sweep.
- A request sent on a former version of the text no longer links to the current text. The choices a member posts from a
  page opened before the text changed are asked again.
- The text of the emails no longer shows HTML entities in names, labels and links.
- The time a request expires says whether it is daylight saving time.

### Security

- Requires `phil/guardian-consent` 0.2.0-alpha: a refusal closes the older links that ask the same feature, and a date
  of birth corrected forgets the choices a member made too young. Earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).
On PostgreSQL, there is nothing to run.

### Changed

- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Security

- On MySQL and MariaDB, the consents of `Ann` no longer count for `ann`, registering `ann` no longer replaces the date
  `Ann` reaches the age of consent, and exporting or erasing a member or a guardian no longer touches another:
  `member_id` and `guardian_id` set no collation, so that they folded case and accents. `BinaryKeysListener` gives them
  `utf8mb4_bin`.

## 0.1.2-alpha - 2026-12-26

### Changed

- The notices of the pages are marked `data-slot="alert"`, without the class `isAlert`, which `phil/ux-css` 0.9 no longer
  has. They need `phil/ux-css` 0.8 or later: with an earlier one, they lose their look.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.1.1-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilGuardianConsentBundle` and its configuration `phil_guardian_consent`: the keys of the tokens and of the
  guardians, the features and their labels, the version of the text, the lifetime and retention of a request, the
  jurisdictions, the layout and the services of the application; a feature, a version or a jurisdiction the library
  refuses stops the build.
- The stores of phil/guardian-consent on Doctrine ORM, mapped on the models of the Domain layer: the minors, the
  requests, consumed in one statement, and the proofs, appended to only; the library's answers written in one
  transaction.
- The confirmation and the handover notice by Mailer's transports, never through a queue.
- The member's pages to ask and to confirm their own choices at the age of consent, and the guardian's page to answer
  without an account, sealed against caches, referrers and search engines, in English and French.
- The guardians named by HMAC-SHA256 of their address under a key of their own.
- `phil:guardian-consent:sweep`, the daily sweep.
- The exporter and eraser of phil/privacy-bundle, module `guardian_consent`, a guardian found by their address.
- The fuzz target `guardian-identifier`.
- The documentation in `doc/`, in English and French.

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- The links of the confirmation and of the handover notice no longer take the host the request named, which its
  client chooses: `mailer.public_origin`, the canonical address of the site, gives their origin, so that a forged
  `Host` header cannot send a guardian, and the confirmation token, to another site. Without it, they take the host of
  the request, which `framework.trusted_hosts` must then bound: in the `prod` environment, the bundle refuses to boot
  when neither is set. Requires `phil/url`, which reads the origin.
