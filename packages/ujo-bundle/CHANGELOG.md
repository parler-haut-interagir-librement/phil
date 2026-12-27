# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/ujo-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.6-alpha - 2026-12-26

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.2.1 and 0.3.

## 0.1.5-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-18

### Changed

- Requires `phil/ujo` 0.2.1, for `Ujo::isBlank()`.
- Accepts `phil/ujo` 0.3, the minor version its main branch opens, as well as 0.2.1.

### Fixed

- `UjoType` reads a document that shows nothing — only blank blocks, such as an empty paragraph posted without a block
  editor — as no value, `null`, so that `NotBlank` refuses it; it read only a document without blocks so.

## 0.1.3-alpha - 2026-12-16

### Changed

- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- Requires `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/form` and `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form`
  `CVE-2026-151734` and `CVE-2026-149616`; `symfony/validator` `CVE-2026-151738` (high).

## 0.1.2-alpha - 2026-11-18

`max_bytes` bounds inline HTML too, on `phil/ujo` 0.1.3.

### Added

- The service `Phil\Ujo\Html\InlineSanitizer`, built with `max_bytes`, which the `Normalizer`, the `HtmlRenderer` and
  `PlainText` read inline HTML through.

### Changed

- `max_bytes` bounds each inline HTML fragment as well as the JSON the decoder reads: a document built in PHP, which no
  decoder sees, is refused all the same when it is rendered or converted to text. `phil/ujo` 0.1.3 or later is
  required.

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilUjoBundle`, configured under `phil_ujo`: `allow_raw`, `max_bytes`, `max_depth`, `max_blocks`,
  `max_html_length` and `max_raw_length`.
- The services of `phil/ujo` — `BlockTypeRegistry`, `Normalizer`, `HtmlRenderer`, `PlainText`, `JsonDecoder` and the
  public `Ujo` —, each under its class name, by `UjoServices`.
- `UjoExtension`: the `ujo_html` and `ujo_text` Twig filters and functions, registered when Twig is installed.
- `UjoType` and `UjoTransformer`: a field holding UJO JSON, kept as canonical JSON or as a `Document`, an invalid
  document failing with the library's message.
- `ValidUjo` and `ValidUjoValidator`: a valid document at the constraint's validation level — its shape by default,
  or what it needs to be published —, of accepted block types when named, with messages in English and French.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
