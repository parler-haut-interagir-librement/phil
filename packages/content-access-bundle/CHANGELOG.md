# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/content-access-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

Development only.

### Changed

- The development requirements accept `phil/commerce-subscription-bundle` 0.3, the minor version of its main branch and
  no earlier one, so that the package installs on its own beside that bundle.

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
