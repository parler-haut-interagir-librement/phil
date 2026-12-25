# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/svg-blocks` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.5-alpha.

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- `Signer` makes the HMAC of a drawing over the block's type, its source and the markup, each after its length, no
  longer separated by NUL bytes, and its keys start with `v3.`: a source holding a NUL byte let the key of one drawing
  stand for markup the author of the document wrote, a script included, which readers' pages then ran. A drawing kept
  with a `v2.` key is not trusted: its block is shown with its own rendering until the document is saved again or drawn
  anew. The [upgrade notes](UPGRADE.md) give the steps.
- `BlockMarkup` draws no block whose source holds a NUL character: the block is listed in `failures`, and `preview()`
  raises `RenderingFailed`.

## 0.1.4-alpha - 2026-12-22

### Changed

- Requires `phil/svg-sanitizer` 0.2 and `phil/ujo` 0.3, the minor versions published on 2026-12-18, and no earlier ones.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/qr-code` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/qr-code` 0.1.2-alpha, which checks the addresses of an email content with `phil/email-address`; earlier
  versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/latex-mathml` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- `Signer` makes the HMAC of a drawing under a key that HKDF-SHA256 derives from the secret with the label
  `Signer::KEY_USAGE` (`phil_svg_blocks.drawing_key`), no longer under the secret itself, and its keys start with
  `v2.`: a digest made for another use of the application's secret never passes for a drawing's key. A drawing kept
  with a `v1.` key is not trusted: its block is shown with its own rendering until the document is saved again or
  drawn anew.

### Changed

- The development requirements ask for the latest minor of each dependency (`symfony/http-client-contracts` 3.8).

## 0.1.0-alpha - 2026-11-13

### Added

- `BlockMarkup`: the `math`, `mermaid`, `chart` and `qrCode` blocks of a UJO document drawn when it is saved, nested
  blocks included, each drawing kept under `rendered` with its key; current drawings kept, stale or forged ones
  dropped and drawn anew, deferred types listed as pending, failures listed with their reason, drawings bounded to
  1 MiB; `preview()` and `draws()`.
- `Rendered`, the result of a pass.
- `Signer`: versioned HMAC-SHA256 keys of the type, the source and the markup, a secret of 32 bytes or more, checked in
  constant time; `trusts()` is the closure of `HtmlRenderer::withStoredMarkup()`.
- `Source`: what each type is drawn from.
- `QrCodeRenderer`, `ChartRenderer` and `MathRenderer` over `phil/qr-code`, `phil/svg-chart` and `phil/latex-mathml`.
- The `MermaidService` port, `HttpMermaidService` with a deadline, no redirect and a size limit, and
  `MermaidRenderer`, whose answer goes through `phil/svg-sanitizer` with `<style>` elements kept, every rule of
  Mermaid's theme placed under the diagram's root, named from its content so that two diagrams on one page never
  share a rule.
- `RenderingFailed` and `InvalidConfiguration`, under the `SvgBlocksException` interface.
- Unit tests, an integration test against the Mermaid service at `PHIL_MERMAID_URL`, and a bench of reading.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
