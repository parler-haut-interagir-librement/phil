# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/guardian-consent-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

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
