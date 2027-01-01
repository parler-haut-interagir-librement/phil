# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/receipt-email` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.3-alpha.

### Changed

- The development requirements accept `phil/email-templates-bundle` 0.5, the minor version its main branch opens, as
  well as 0.4.
- The development requirements accept `phil/commerce-bundle` 0.9, the minor version its main branch opens, as well as
  0.8.

### Security

- Refuses `phil/email-templates-bundle` before 0.5.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

## 0.3.2-alpha - 2026-12-29

### Security

- Refuses `phil/commerce-bundle` before 0.8: on MySQL and MariaDB, those versions took two orders whose numbers differ by
  case for one. Run its migration on MySQL and MariaDB.

## 0.3.1-alpha - 2026-12-26

### Changed

- The development requirements accept `phil/commerce-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Security

- Refuses `phil/email-templates-bundle` before 0.4.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

## 0.3.0-alpha - 2026-12-18

### Added

- `TransactionalCheck` takes the CSS functions an application allows besides those that load nothing: the list stays
  strict by default, and a function that loads or runs — `url()`, `image-set()`, `src()`, `image()`, `cross-fade()`,
  `element()`, `paint()`, `expression()` and their prefixed forms — or a name that is not a CSS name is refused with
  `InvalidReceipt`. See [Sending](doc/sending.md).

### Changed

- The development requirements take `phil/paged-media` 0.2, the minor version published on 2026-12-16, and no earlier
  one.
- The development requirements take `phil/commerce-bundle` 0.6, the minor version released with it, and no earlier one.

### Security

- `TransactionalCheck` reads the styles of a receipt as a browser tokenizes them, comments dropped and escapes decoded,
  and allows only the CSS functions and at-rules that load nothing. Before, it looked for `url(` and `@import` as
  written: `u\72l(https://…)`, `image-set("https://…")` or `@\69mport` loaded a remote resource the client could count.
  A receipt calling another function — `image-set()`, `src()`, `image()`, `expression()`, an unknown one —, holding
  another at-rule — `@namespace`, an unknown one — or a `url()` a browser would not read is now refused.
- `TransactionalCheck` refuses an element of an inline SVG whose `href` or `xlink:href` names an address: `<image>`,
  `<use>`, `<feImage>`, a gradient or a pattern loads what it names, and an `<svg><image href="https://…">` was a
  tracking pixel no rule saw. Such an element refers to a fragment of the receipt (`#id`) or to `cid:` only; a link of
  an SVG, `<a>`, is a link, whose `xlink:href` carries no tracking parameter either. See [Sending](doc/sending.md).
- Refuses `symfony/mailer` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/mailer` `CVE-2026-149610` and `CVE-2026-151733`.

## 0.2.1-alpha - 2026-12-16

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/mime` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/mime` `CVE-2026-149604` (high),
  `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`.

## 0.2.0-alpha - 2026-12-01

### Added

- `SendPaymentReceiptHandler` and `SendDonationReceiptHandler` handle a Mailer transport past the limit of its own
  `rate_limiter`: they throw a `RecoverableMessageHandlingException` whose delay is the limiter's, for Messenger to send
  the receipt again once the limiter allows it. See [Sending](doc/sending.md).

### Changed

- The development requirements accept `phil/email-templates-bundle` 0.2, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.

## 0.1.0-alpha - 2026-11-27

### Added

- `PaymentReceipt`, `ReceiptLine`, `ReceiptCharge`, `TaxAmount`, `Party` and `PaymentDocument`: a payment receipt or a
  credit note as its issuer numbered it, every amount a `Money` in one currency, the taxes per line and summed by rate
  code, those the prices included marked, never computed again.
- `Donation`, `DonationReceipt` and `GiftKind`: the official donation receipt, with every statement the Canada Revenue
  Agency lists for a registered charity, the eligible amount as the gift less the advantage, always above zero, and the
  description and appraiser of a gift of property.
- `DonationReceipts`, `DonationReceiptNumbering` and `DonationReceiptRepository`: donation receipts issued in their own
  series of serial numbers, never shared with the payment receipts.
- `ReceiptMessage`: the template key, the locale and the typed variables of a receipt's email, holding nothing but the
  receipt and the recipient's name.
- `ReceiptRenderer`, `RenderedReceipt` and `InlineImage`: the port that renders a message into a subject, a preheader,
  an HTML part, a plain-text part and images embedded as `cid:`.
- `TransactionalCheck`: a rendered receipt refused without a plain-text part, with a remote image, a tracking pixel, a
  script, a frame, a remote style sheet, or a link carrying a tracking parameter.
- `ReceiptEmails` and `Recipient`: the Symfony Mime `Email` of a receipt read again by its number, marked
  `Auto-Submitted: auto-generated`, its PDF attached only when asked for.
- `CommercePaymentReceipts` and `CommerceReceiptPdf`: the receipts and credit notes of `phil/commerce-bundle`, and
  their PDF by locale or language.
- `EmailTemplatesRenderer` and the default templates `receipt` and `donation-receipt`, in English and in French, for
  `phil/email-templates-bundle`.
- `PagedMediaDonationReceiptPdf`: the PDF of a donation receipt with `phil/paged-media`, its labels in English and in
  French, the image of the signature.
- `SendPaymentReceipt`, `SendDonationReceipt` and their handlers: Messenger messages that carry a receipt's number
  only, handled by a worker that sends through a Mailer transport.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
