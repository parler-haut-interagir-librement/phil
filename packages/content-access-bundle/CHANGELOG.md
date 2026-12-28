# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-access-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Fixed

- The documentation says that `for_days` never closes for a feature given by a subscription.

### Security

- Refuses `phil/commerce-subscription-bundle` before 0.6: on MySQL and MariaDB, the subscription of `Ann` was found
  for `ann`. Run its migration on MySQL and MariaDB.

## 0.1.3-alpha - 2026-12-26

### Security

- Refuses `phil/commerce-subscription-bundle` before 0.5.0-alpha when installed: the earlier versions moved a gift of
  several periods to a higher tier for the price of one.

## 0.1.2-alpha - 2026-12-22

### Changed

- The development requirements take `phil/commerce-subscription-bundle` 0.4, the minor version released with it, and no
  earlier one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.1-alpha - 2026-12-16

### Changed

- The development requirements accept `phil/commerce-subscription-bundle` 0.3, the minor version of its main branch and
  no earlier one, so that the package installs on its own beside that bundle.
- The development requirements take `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/security-core` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/content-access` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-29

### Added

- `PhilContentAccessBundle` and its configuration `phil_content_access`: the type of the cut block, the selector of the
  reserved part, the largest policy read, the grants kept per request, the subscriptions as grants; values outside
  their bounds refused.
- `TokenViewers`: the viewer from Symfony Security — the user by `AccessSubject::accessId()` or the identifier Symfony
  knows them by, the roles the token reaches through the role hierarchy, those that are not identifiers left out and a
  hundred kept, the verified email domain of an `AccessSubject`, the client address of the main request.
- `ContentAccess`: the decision for the viewer of the request or another, with the facts of the tagged providers, a fact
  given twice refused (`ConflictingFact`); a content everyone reads decided without reading the viewer, so that the
  session stays unread; the visible blocks of a UJO document and the schema.org properties of the policy.
- `RequestEntitlements`: the grants of the tagged sources joined, read once per person and request, the oldest read
  forgotten past the configured capacity, forgotten on demand, reset between requests of a worker.
- The registry of condition types: the generic comparisons, the application's tagged types and the four types of
  access, read by the `AccessPolicyReader` service.
- `ContentAccessVoter`: `phil_content_access.read` and `phil_content_access.view` on a `ProtectedContent` or an
  `AccessPolicy`, for the token's user, a refusal carrying the reason code only.
- The Twig functions `content_access()`, `content_visible_blocks()` and `content_access_structured_data()`.
- `DecisionResponses`: a hidden content answered with the 404 of a missing one; a personal decision kept out of every
  cache.
- `phil:content-access:lint-policy`: stored policies checked against the registry, read within the configured limit,
  their fingerprint printed.
- `SubscriptionEntitlements`: the features of phil/commerce-subscription-bundle as grants of the source `subscription`,
  when that bundle is enabled.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
