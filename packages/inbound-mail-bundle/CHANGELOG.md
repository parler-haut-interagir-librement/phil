# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/inbound-mail-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Changed

- The development requirements accept `phil/helpdesk-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

### Fixed

- A reply written between the quoted lines is kept whole, with the quotes it answers: `ReplyExtractor` cut it at the
  first `On … wrote:` or `Le … a écrit :`, and the rest never reached the request, without a sign.
- `HelpdeskReplies` files once a mail without a `Message-ID`, or with one the help desk cannot note, that a stopped
  worker hands again: it notes the key of the message instead.

## 0.1.2-alpha - 2026-12-29

### Security

- Refuses `phil/helpdesk-bundle` before 0.5.0-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.

### Changed

- Requires `symfony/event-dispatcher`: the bundle dispatches events, and an application without it dispatched none.

## 0.1.1-alpha - 2026-12-26

### Changed

- The development requirements take `phil/conversation-bundle` 0.3, its latest security release, and no earlier one.
- The development requirements take `phil/helpdesk-bundle` 0.4, the minor version its main branch opens, and no earlier
  one.
- The development requirements accept `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.
- The development requirements name `phil/user-blocks` 0.1.

### Fixed

- A mail to a help desk whose handling failed halfway was answered twice, or opened a request twice, when it came back,
  and two workers with the same mail each filed it. `HelpdeskReplies` notes the mail with its answer or its request,
  both or neither.
- A reply of a requester who had left the conversation of their request failed each time. It is filed, and brings them
  back.

### Security

- Refuses `phil/helpdesk-bundle` before 0.4.0-alpha, its latest security release, when installed; earlier versions are
  no longer accepted.
- Requires `phil/mime-reader` 0.2.0-alpha, its latest security release, at least; earlier versions are no longer
  accepted. A message written to hide an attachment from the scan is now held as `truncated`, or its attachment is found
  and scanned.

## 0.1.0-alpha - 2026-12-18

### Added

- `InboundMailReceiver`, the port of every input: a raw message kept under its key, read by phil/mime-reader, routed,
  screened and handed to its route's handler as a `Delivery`, delivered or held, with a `Receipt` of its outcome.
- Keys from the `Message-ID` and the recipients, so that a message fetched or posted twice is processed once.
- Routes by address with every sub-address, or by domain, tried in their order.
- The screening: `Auto-Submitted` messages ignored; `Authentication-Results` read from the trusted servers only (RFC
  8601, comments and quotes, bounded, fuzzed), a DMARC failure rejected, a message nothing authenticates held or
  rejected, DKIM and SPF aligned only with the author's domain or a parent of it; a sender directory; messages cut by a
  limit held; attachments scanned by phil/upload-scan, an infected one rejecting its message.
- Signed reply addresses (`local+r-<thread>-<signature>@domain`) that give a reply its thread, a forged one held.
- The reply text without the quoted message or the signature, in English and French, fuzzed.
- `FilesystemRawMessageStore`, one file per key linked into place, sealed by `KeyManagementSealer` through Symfony's
  KeyManagement component, and `InMemoryRawMessageStore`.
- `phil:inbound-mail:receive`, the mail server's pipe, answering in the codes of `sysexits.h`, and
  `phil:inbound-mail:incinerate`, which removes the messages older than the retention.
- `RawMimeRequestParser` on Symfony's Webhook component, for a relay's signed posts read to their ceiling by
  phil/safe-http, the message kept before the answer and the remote event carrying its key alone;
  `InboundMailConsumer`, which processes it.
- `PostmarkRequestParser`, `MailgunRequestParser` and `SesRequestParser`, the webhooks of Postmark, of Mailgun's
  forward of the whole message, signed, and of Amazon SES through SNS, its signatures (versions 1 and 2) and allowed
  topics checked, its certificates fetched from Amazon's hosts only, its subscriptions confirmed; `KeptEvent`.
- `ImapMailbox` over implicit TLS, without PHP's IMAP extension, behind `MailboxInterface`, and
  `phil:inbound-mail:fetch`, which keeps, marks read or deletes, then processes.
- Messages noted processed by the store: a message whose handler failed is processed again when it comes back, and
  `phil:inbound-mail:replay` processes messages again by key, or those never processed.
- `PublicSuffixList`, read from the file `public_suffix_list` names, for DMARC's relaxed alignment by organizational
  domain, internationalized domains in their ASCII form.
- The reason `too_deeply_nested`, apart from `truncated`, under `max_depth`.
- The attachments of a forwarded message scanned, each with its provenance: the `ForwardedMessage`s it came through.
- `ThreadSubject` and `InboundMessage::threadSubject()`, a subject without its reply and forward prefixes.
- The event `InboundMailScreened`, with the key, outcome, route and reasons only.
- `HelpdeskReplies`, a handler ready to use that files the mail of a help desk address into the requests of
  phil/helpdesk-bundle: by a signed reply address, `In-Reply-To` or `References`, or probably by its subject within a
  window, which `RequestFoundBySubject` announces; otherwise it opens a request (VA22, Q14).
- The configuration `phil_inbound_mail`, and its documentation in `doc/`, with its French mirror.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_inbound_mail.yaml`, with the key
  `inbound-mail` and the KeyManagement client it needs, and its trusted servers and routes commented.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Security

- Refuses `symfony/http-foundation` and `symfony/webhook` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high),
  `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/webhook` `CVE-2026-149651`.
- Requires `phil/upload-scan` 0.1.2-alpha or later, its latest security release.
