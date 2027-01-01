# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/contact-form-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

**To do when upgrading**: a consent box written by hand, with `value="1"`, is refused: render it with the form. See
[Asking for a consent](doc/page.md#asking-for-a-consent).

### Security

- The proof of a consent names the text the page showed. It took the text and version in force when the form was sent:
  changed in between, the proof quoted a text the visitor never read. The box now sends the fingerprint of its text; when
  it differs, the page answers `422`, keeps the message, clears the box and shows the new text. A page opened before the
  deployment asks for the consent again, once.
- The log of a refused message holds the class and the code of the failure, no longer the text of the mail server, which
  may quote the addresses of the visitor and of the site. Lines already written are not cleaned. An alert that reads
  `reason` in the context now reads `error` and `code`.

### Fixed

- A second message refused from the page that thanks for the first no longer shows the thanks beside the error.
- A subject of `0` is in the body of the email too, not only in its header.

## 0.3.0-alpha - 2026-12-26

### Added

- The form asks for a consent when `consent.text` gives its text, in a box of its own, never ticked in advance nor
  required; the email carries the proof of it: the text shown, the version of the form, the page and the date. See
  [Asking for a consent](doc/page.md#asking-for-a-consent).

### Changed

- Requires `psr/clock` and `symfony/translation-contracts`.

### Fixed

- The form's CSRF token is stateless, under its own identifier `phil_contact_form`: it fell back to the session,
  whatever the application's configuration, so the page started a session. The documentation lists the traps of that
  protection, and why the page stays out of HTTP caches.

## 0.2.4-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/spam-protection-bundle` 0.4.3-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.3-alpha - 2026-12-18

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.

## 0.2.2-alpha - 2026-12-16

### Changed

- Requires `phil/spam-protection-bundle` 0.4, the minor version published on 2026-12-11, and no earlier one.
- The development requirements take `phil/spam-protection` 0.2, the minor version published on 2026-12-08, and no
  earlier one.

### Security

- Requires `symfony/form`, `symfony/http-foundation`, `symfony/mailer`, `symfony/mime` and `symfony/validator` 8.2.2:
  the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer
  accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`; `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/mailer` `CVE-2026-149610` and `CVE-2026-151733`;
  `symfony/mime` `CVE-2026-149604` (high), `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and
  `CVE-2026-149608`; `symfony/validator` `CVE-2026-151738` (high).
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/spam-protection-bundle` 0.4.2-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.1-alpha - 2026-12-08

### Security

- The `sender` and each of the `recipients` of the configuration are checked by `phil/email-address` instead of PHP's
  `FILTER_VALIDATE_EMAIL`, as in the other PHIL packages: an address whose domain is in another script,
  `contact@exemple.québec`, is accepted; a quoted part before the @, an IP address for a domain and a space around the
  address are refused. Requires `phil/email-address` 0.1.

## 0.2.0-alpha - 2026-12-01

### Added

- The contact page answers a Mailer transport past the limit of its own `rate_limiter` as it answers a refusal of the
  transport, `503` with the form still filled, plus a `Retry-After` of the seconds until the limiter allows another
  message; it logs a warning, never the message. See [The page](doc/page.md).

### Changed

- `sender` is optional: without it, a message takes the Mailer's global `From` header, `framework.mailer.headers.From`,
  so that the site names its sender once. `GlobalSenderPass` fails the build when there is neither.
  `ContactMailer` takes a `?string` sender.

### Security

- Requires `phil/spam-protection-bundle` 0.3.2-alpha, which keeps the nonce of a token out of its lock and cache keys
  and derives the key of the counts per client by HKDF, and no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.2-alpha - 2026-11-24

### Changed

- `ContactMailer` takes a Mailer `TransportInterface`, the service `mailer.transports`, instead of `MailerInterface`.
- `symfony/messenger` is in `require-dev`, for the test that routes `SendEmailMessage` to an asynchronous transport.
- Requires the latest minor of each dependency (`twig/twig` 3.31, `phil/spam-protection-bundle` 0.3).

### Fixed

- `phil/spam-protection-bundle` 0.3 is accepted beside 0.1 and 0.2: the package did not install beside the version
  published on 2026-11-20.

### Security

- A contact message no longer goes through `MailerInterface`, which put a `SendEmailMessage` on the bus when the
  application routed it: the unrendered email, with the visitor's name, address and message in its context, kept by
  the Messenger transport and its failure transport. The email is rendered and sent in the request, through the Mailer
  transports, and a refusal of the transport reaches the page at once.

## 0.1.1-alpha - 2026-11-17

### Changed

- It accepts `phil/spam-protection-bundle` 0.2 beside 0.1.

## 0.1.0-alpha - 2026-11-11

### Added

- `ContactMessage`, which checks the email address by RFC 5322 without warnings, so an address Symfony Mime refuses
  in `Reply-To`, such as `a..b@example.com`, is a wrong field answered with `422`; `Recipients` and
  `ConfiguredRecipients`; `ContactFormType`, `ContactMailer`, `ContactFormController`; `config/routes.php`.
- `PhilContactFormBundle`, extension alias `phil_contact_form`, with the keys `sender`, `recipients`,
  `subject_prefix` and `template`.
- The templates of the page and of the email; the labels in English and French, in `translations/`.
- The documentation in `doc/`, one file per topic, indexed by the README; `doc/mailing.md` says that with an
  asynchronous Messenger transport a failure surfaces in the worker rather than on the `503` page, and that the
  queued messages hold personal information that needs a retention rule.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
