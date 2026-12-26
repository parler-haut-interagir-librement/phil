# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/invitations` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Changed

- Accepts `phil/access-links` 0.3, the minor version its main branch opens, as well as 0.2.
- The development requirements name `phil/bench`, which runs the benchmarks.
- The documentation applies the grant in the transaction of `accept()`, so that a membership that fails does not leave
  an acceptance that gave nothing, and says how to recover one.

### Security

- `Invitations::resend()` refuses a personal invitation whose address holds another one to the same scope, pending or
  accepted, by `AlreadyInvited`, and an expired one past `maxPending`, by `QuotaExceeded`. An expired invitation sent again
  gave a second, wider grant to someone who had accepted another one, and passed the limit of pending invitations.

## 0.2.1-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.2.0-alpha - 2026-12-16

### Changed

- `Contract\InvitationStoreInterface::accept()` and `decline()` take the hashes the link was found by, after the
  invitation identifier; a store of the application adds them to the condition of its write.
- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- A link sent again no longer accepts nor declines: `accept()` and `decline()` found the invitation by its link, then
  wrote by its identifier alone, so that a request holding the former link, leaked or forwarded, could still use a
  place or decline the invitation after `resend()` had replaced it. Both stores now write only where the invitation
  still has that link, in the same conditional `UPDATE` as the other conditions, and a member who accepted is told so
  again only through the current link.
- Requires `phil/access-links` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-08

### Added

- `Invitations`: personal invitations to one email address, kept only as its keyed hash, one pending per address and
  scope; shared links accepted by 1 to 10 000 people, from 1 to 16 allowed email domains when some are given; links of
  `phil/access-links` tokens, hashed under its ordered keys; opening without side effect; accepting once per person with
  the same verified address or an allowed domain, the grant handed back; declining, resending with a fresh link and
  validity, revoking; `sentBy()`, `acceptances()`, `remainingFor()` and `purge()`.
- `InvitationPolicy`: seven days of validity and ninety at the most, twenty pending invitations and fifty created per
  day for each inviter, three sends again, fifty uses for a shared link, each limit configurable.
- `Invitation`, `InvitationKind`, `InvitationStatus`, `Grant`, `IssuedInvitation`, hidden from dumps and never
  serialized, `OpenedInvitation`, `Acceptor`, `Acceptance`, `AcceptedInvitation`, `AcceptOutcome` and `Refusal`.
- `EmailAddress`, read strictly, internationalized domains in Punycode by `phil/url`; `AddressHasher` and `Identifier`.
- `Contract\InvitationStoreInterface`, `InMemoryInvitationStore` and `Dbal\DbalInvitationStore`, two tables with
  conditional writes, the acceptance and its use in one transaction.
- `Exception\InvitationsExceptionInterface`, `InvalidInvitation`, `AlreadyInvited`, `QuotaExceeded`,
  `AcceptanceRefused` and `UnknownInvitation`.
- The fuzz target `email-address` and the benchmark `InvitationsBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
