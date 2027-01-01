# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/email-address-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Fixed

- `CacheBounceHistoryRepository` counts the soft bounces to the end of the window: the cache forgot them at its last
  second, and up to three days early with a window of 31 days or more.
- Without JavaScript, the suggestion or the warning of `EmailAddressType` shows on a field that has a help text too,
  before it: it was left out.

## 0.2.0-alpha - 2026-12-26

### Added

- `bounces.lock_factory`, the lock factory under which the bounce history is read and written: `lock.factory` when the
  application has it, by default; `null` for none.

### Changed

- **Break.** `BounceHistoryRepository` gains `release()`, which gives up a claim, and `recordSoftBounce()` takes the key
  of the notice as its second argument, so that a notice recorded twice counts once. An implementation of your own adds
  both. The soft bounces the cache pool already holds still count.
- Requires `phil/bounce-parser` 0.2, which reads the type of a provider's bounce.
- `BounceNotice::key()` names the kind of the notice too: a notice decided before the update and received again after it
  is decided once more.

### Fixed

- Two workers that receive bounces at the same time no longer both decide the same notice, nor lose a soft bounce:
  `CacheBounceHistoryRepository` reads and writes each entry under a lock, when the application has `symfony/lock`. Give
  the workers of several servers a lock store they share.
- A bounce decision is no longer lost when a listener of `BounceDecided` fails: the notice stayed marked as decided, its
  next reception was a `Duplicate`, and the address was never suspended. The notice is now decided and announced again
  when it comes back, and its soft bounce counts once. A listener can therefore see a decision twice: it recognizes it by
  `$event->notice->key()`.
- `MaildirBounceMailbox` no longer loads the names of a whole `new/` folder to read its first messages: it holds the
  names of the oldest ones only, as many as the limit. A mailbox flooded with bounces no longer fills the memory of the
  command that reads it. A message it cannot read no longer counts within the limit.
- A `bounce` or `dropped` event of a provider's webhook suspends the address only when the failure is permanent or its
  type unknown: a full mailbox, a message refused for its content or its sender's reputation are soft bounces, and an
  automatic reply gives no notice. Someone the provider holds as unsubscribed, code 606 of Mailgun, asks to leave and
  their address is no longer suspended. The fifteen Mailer bridges that report bounces are tested through their
  converters. See [A provider's webhook](doc/bounces.md#a-providers-webhook).
- A permanent failure, or a complaint, that follows a delay of the same message is decided: a provider that names both
  after the message had the second taken for a duplicate.

## 0.1.3-alpha - 2026-12-18

### Security

- Refuses `symfony/form` and `symfony/routing` before 8.2.2 when installed: the package runs them when the application
  has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no
  longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`; `symfony/routing`
  `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.

## 0.1.2-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation` and `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/validator` `CVE-2026-151738` (high).
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

The address fingerprints change at the update; a fingerprint stored before it no
longer matches its address, so compute again those an application keeps.

### Security

- The address fingerprints were the HMAC under `fingerprint_key` itself, `%kernel.secret%` by default, which other
  bundles keyed their own hashes of the same address with, so that two pseudonymous records joined on it.
  `EmailAddresses` derives the key of `AddressFingerprint` by HKDF-SHA256 under `phil_email_address.fingerprint`
  (`EmailAddresses::FINGERPRINT_USAGE`).

## 0.1.0-alpha - 2026-11-24

### Added

- The bundle `PhilEmailAddressBundle` and its configuration `phil_email_address`: the policy, the sites and lists,
  the DNS, the suggestions and the bounces.
- The constraint `DeliverableEmailAddress` of `phil/email-address` on the container: the library's lists, the
  configured disposable domains, the configured resolver behind a cache, and the configured suggester.
- `EmailPolicy` and `EmailPolicies`: the policy of the bundle, of the current site (`CurrentSite`) and of a list, laid
  over each other; `UnknownEmailList` for a list the configuration does not hold.
- The constraint `AcceptedEmailAddress`, checked through `DeliverableEmailAddress` with the policy in force.
- `EmailAddresses`: the normalized form, the comparison of two addresses, the keyed fingerprint `AddressFingerprint`,
  and the role addresses, warned about and accepted.
- `EmailAddressType`: the constraint, the Stimulus controller, and the suggestion or the role warning as the field's
  help once the form is submitted.
- The route `phil_email_address_domains` and `EmailDomainsController`: the known domains, the top-level slips and the
  role addresses in JSON, public, kept a day, with an ETag.
- The Stimulus controller `phil--email-address-bundle--email-address`: the suggestion with a button that takes it, the
  role warning, in a live region; the lists read once per page.
- `CachedMailDomainResolver`, which keeps the answers of a resolver in a cache pool.
- `BounceRules`: a hard bounce suspends, soft bounces count up to a threshold within a sliding window, an
  authenticated complaint unsubscribes, a complaint no authenticator vouches for goes to review, the same notice is
  decided once; each decision dispatched as `BounceDecided`.
- `BounceNotice`, `NoticeKind`, `NoticeSource`, `BounceDecision`, and `BounceNotices`, which reads the reports of the
  bounce parser, the signed return path and the events of a webhook.
- `BounceHistoryRepository`, with `CacheBounceHistoryRepository` and `InMemoryBounceHistoryRepository`.
- `MailerEventConsumer`, which consumes the mailer events of a provider's webhook through RemoteEvent.
- `BounceIngestor` and the command `phil:email-address:read-bounce`, for a raw message from a file or the standard
  input.
- The port `BounceMailbox`, `MaildirBounceMailbox`, `MailboxPoller` and the command `phil:email-address:poll-mailbox`.
- `BounceDecidedMessage` and `ForwardBounceDecision`, which send each decision on through Messenger without the
  address.
- The validator messages of `DeliverableEmailAddress` in French, and the field's messages in English and French.
- The Flex recipe, in `recipe/0.1`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
