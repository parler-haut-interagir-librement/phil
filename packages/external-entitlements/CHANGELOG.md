# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/external-entitlements` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Fixed

- A payment delivered late, or twice, no longer shortens a period already paid: a Ko-fi payment of December read after
  the one of January cut the supporter's month. The latest end is kept, for a lapsed or cancelled membership of any
  platform. See [How a membership becomes entitlements](doc/usage.md#how-a-membership-becomes-entitlements).

## 0.2.0-alpha - 2026-12-26

### Added

- `Contract\EmailMembers`, the port by which the application names the member who paid with an email address,
  matched to an address the account has confirmed, and `HashedEmailMembers`, its default: the SHA-256 of the address,
  so that nothing is kept in clear. `KofiWebhook`, `KofiPayment::fromJson()` and `fromDocument()` take it.

### Changed

- `Ledger`: a level changed at a payment of a lapsed or cancelled membership, as on Ko-fi, takes effect with that
  payment; the features of the former level keep the end they were paid until, where they were extended to the end of
  the new period before.

## 0.1.0-alpha - 2026-12-16

### Added

- `Entitlement`: a feature held by a member of a source from a start until an end, or with no end; half-open, in UTC.
- `Membership` and `MembershipStatus`: what an adapter read about a supporter — active, lapsed, cancelled, revoked or
  a follower who never paid —, the levels held and the end of the paid period.
- `FeatureMap`: the features of each level and of any paying supporter; levels rather than a minimum amount.
- `Ledger`: applies a membership and returns each `Change` (granted, extended, shortened, ended); a lapsed or
  cancelled supporter keeps every feature until the end of the paid period, a refund or a fraud ends them now;
  `reconcile()` rereads a source, reads it whole before applying it, and ends the open entitlements of the members it
  no longer lists; `has()` and `features()` at a moment.
- `Contract\EntitlementStore` and `InMemoryEntitlementStore`.
- `Patreon\PatreonMember`: a member resource of the API v2 read into a membership, its paid period from the next
  charge, or from the last paid charge and its cadence; each refusal with its place; 4 MiB at most.
- `Patreon\PatreonWebhook`: the HMAC-MD5 signature checked in constant time; member events read, deletions as
  cancellations; other events ignored.
- `Patreon\PatreonMembers`: every member of a campaign, pages of 500, no redirect, a bounded wait, a next page only on
  Patreon's API, 1000 pages at most.
- `Kofi\KofiPayment`: a Ko-fi subscription payment read as a cancelled membership paid for one month, so that a late
  or replayed payment never opens an entitlement without end; donations, commissions and shop orders ignored; the
  member id as the SHA-256 of the email address, the level from the tier name.
- `Kofi\KofiWebhook`: the verification token of the `data` field compared in constant time before the payment is read.
- `GitHubSponsors\GitHubSponsorship`: each action of a `sponsorship` payload read — in force as active with no end,
  an announced cancellation ending at its effective date, a cancellation, an announced downgrade ignored until it
  takes effect —, one-time sponsorships ignored.
- `GitHubSponsors\GitHubSponsorsWebhook`: the HMAC-SHA256 signature checked in constant time; other events ignored.
- `GitHubSponsors\GitHubSponsors`: every active monthly sponsor of a user or an organization from the GraphQL API,
  private ones included, pages of 100, no redirect, 1000 pages at most, unavailable on a GraphQL error.
- `OpenCollective\OpenCollectiveMembers`: every active recurring contributor of a collective from the GraphQL API v2,
  one membership per account with every tier, paid through the latest next charge; Open Collective's unsigned
  webhooks are not read.
- An id may hold `=`, the padding of GitHub's node ids.
- `ExternalEntitlementsException`, `InvalidEntitlement`, `InvalidPayload`, `RejectedWebhook` and `SourceUnavailable`.
- The fuzz targets `patreon-member`, `kofi-payment` and `github-sponsorship`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
