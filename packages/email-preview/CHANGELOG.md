# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/email-preview` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.7-alpha.

### Security

- Requires `phil/email-templates-bundle` 0.4.2-alpha, its latest security release; earlier versions are no longer
  accepted.
- A report no longer names the recipient of the email. The address of a tracking pixel, of a link missing from the
  plain-text part or of `List-Unsubscribe` is quoted without its query, its mailbox and the segments of its path that do
  not read as words, and `[recipient]` stands for each recipient token in what any rule quotes, the rules of an
  application included. A report kept in a log held the address of the person, or the link that unsubscribes them.

### Changed

- Accepts `phil/email-templates-bundle` 0.5, the minor version its main branch opens, as well as 0.4.1.
- `text-part` reports a link whose address is relative, such as `/account`: it leads nowhere from an email, and the
  plain-text part left it out without a word.

### Fixed

- `tracking-pixel` finds a recipient token of which only some characters are encoded, such as `ana%2Bclub@a.test`.

## 0.1.6-alpha - 2026-12-29

### Changed

- The development requirements ask for `egulias/email-validator` 4.0.7: up to 4.0.5, checking a long Unicode domain name
  could use a lot of processor time (GHSA-8fc8-4g95-gg3h).

### Security

- Requires `phil/email-templates-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.5-alpha - 2026-12-26

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Requires `phil/email-templates-bundle` 0.4.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.4-alpha - 2026-12-22

### Security

- Requires `phil/email-templates-bundle` 0.3.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.3-alpha - 2026-12-16

### Security

- Requires `symfony/mime` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/mime` `CVE-2026-149604` (high),
  `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and `CVE-2026-149608`.
- Requires `phil/email-templates-bundle` 0.2.3-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/email-templates-bundle` 0.2.1-alpha, which no longer accepts the versions of `phil/markup` before its
  security fix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Changed

- Requires `phil/email-templates-bundle` 0.2, the minor version published on 2026-12-01, and no earlier one.

## 0.1.0-alpha - 2026-11-27

### Added

- `EmailChecker`, which checks an email without sending it against its rules, `DefaultRules::all()` by default, and
  keeps no state between two emails.
- `CheckedEmail`, an email as the rules read it, its HTML parsed once by `Dom\HTMLDocument`; read from a
  `RenderedEmail` of phil/email-templates-bundle or from a `Symfony\Component\Mime\Email`, and refused with
  `EmailTooLarge` above 2 MiB of HTML.
- `Sending`, what the rendering does not say: a bulk sending, its headers, and the values that identify the recipient.
- The `Rule` interface, to add or replace a check.
- The `text-part` rule: a plain-text part that gives every `http:`, `https:` and `mailto:` address of the HTML.
- The `one-click-unsubscribe` rule: on a bulk sending, `List-Unsubscribe` with an `https:` address and
  `List-Unsubscribe-Post: List-Unsubscribe=One-Click`, as RFC 8058 describes them.
- The `tracking-pixel` rule: no remote image of one pixel or less, and no image address that carries a value of the
  recipient.
- The `no-style-element` rule: no `<style>` element left once the styles are inlined.
- The `max-width` rule: no element wider than 600 pixels by default, by attribute or style.
- The `subject-length` rule: a warning above 50 characters by default, counted as graphemes.
- `Report` and `Finding`, with errors and warnings, written as text, as an escaped HTML fragment and as JSON.
- `PreviewChecks` and `CheckedPreview`: each preview of a template, rendered by the `PreviewRenderer` of
  phil/email-templates-bundle with its sample data, and its report.
- A benchmark of the check of a newsletter of some 300 KB.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
