# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ownership-transfer` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
