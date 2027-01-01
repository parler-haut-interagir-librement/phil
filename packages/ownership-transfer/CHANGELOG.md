# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ownership-transfer` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Security

- `accept()` asks the policy again whether the former owner may keep the role offered, and throws the new `RoleRefused`
  when it may not: a role withdrawn while the offer waited was still given. The offer still waits. See
  [Upgrading](doc/upgrading.md#from-02-to-03).

### Fixed

- Forgetting a member records the offers whose time had run out as expired, not as cancelled.
- A forced transfer sends the event of the offer it ended even when a listener of `OwnershipTransferred` fails.

## 0.2.0-alpha - 2026-12-26

### Added

- `Contract\TransactionInterface`, the optional last argument of `OwnershipTransfers`: `accept()` and `force()` move the
  resource and record the transfer in one transaction, and send the events once it is committed.
- **Break.** `OwnershipTransferStoreInterface` gains `waitingTo()` and `waitingFrom()`, which a store of the application
  implements. See [Upgrading](doc/upgrading.md#from-01-to-02).

### Changed

- **Break.** A forced transfer sends `OwnershipTransferred` before the event of the offer it ended, not after.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A forced transfer is on record, with the administrator and the reason, before any event is sent: a listener of
  `TransferCancelled` that failed lost both, while the resource had moved.
- The offer of a former owner no longer holds back the owner of the resource: it is cancelled when they make theirs.
- Expired offers that `expire()` has not ended yet no longer hide the ones that wait from `offersTo()` and
  `offersFrom()`, nor lift the limit of fifty offers per recipient.
- A reason of several lines sent by a browser is accepted: its line breaks, CRLF or CR, become `\n`, and count as one
  character.

## 0.1.0-alpha - 2026-12-16

### Added

- `OwnershipTransfers`, the service: `offer()`, `accept()`, `decline()`, `cancel()`, `force()`, `expire()`, `find()`,
  `pendingFor()`, `offersTo()`, `offersFrom()`, `historyOf()`, `exportOf()`, `forgetMember()` and `forgetResource()`;
  an offer waits seven days by default, one hour to thirty days as the application chooses; one offer per resource,
  fifty waiting per recipient, reads of 1 to 1 000.
- Offers checked again on acceptance: an offer whose maker no longer owns the resource is cancelled, and the policy is
  asked again about the recipient.
- Transfers forced by an administrator with a reason of 1 to 500 characters, resources without an owner included; the
  offer waiting on the resource is cancelled.
- `Transfer`, a transfer kept: its identifier, a ULID, its resource, former owner, recipient, role kept, status, the
  moments it was offered, expires and was settled, who settled it and the reason of a forced transfer;
  `isPendingAt()`, `settled()`, `involves()`, `withoutMember()`, `toArray()`.
- `Status`: pending, accepted, declined, cancelled, expired and forced; `moved()`.
- `ResourceRef`, a resource of the application by type and identifier, never copied; `fromKey()`, `key()`, `equals()`.
- `Identifier`, the checks of members, names, transfer identifiers and reasons.
- `Contract\OwnerRegistryInterface`, the application's record of who owns what, and `InMemoryOwnerRegistry`.
- `Contract\TransferPolicyInterface`, who may receive, which roles a former owner may keep, who may force; and
  `NamedAdministrators`, the default, from lists of administrators and roles.
- `Contract\OwnershipTransferStoreInterface` and `InMemoryOwnershipTransferStore`.
- The events `TransferOffered`, `TransferDeclined`, `TransferCancelled`, `TransferExpired` and `OwnershipTransferred`,
  with identifiers only.
- The exceptions `InvalidTransfer`, `NotOwner`, `NotAllowed`, `RecipientRefused`, `TransferNotFound`,
  `TransferNotPending`, `TransferPending` and `OfferLimitReached`, under
  `Exception\OwnershipTransferExceptionInterface`.
- The benchmark `OwnershipTransfersBench`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
