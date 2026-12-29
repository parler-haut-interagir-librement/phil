# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/svg-blocks-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.6-alpha.

### Security

- **Rebuild the image of the Mermaid service**: it now takes KaTeX 0.18.2 at least, which fixes CVE-2026-103923
  (GHSA-238p-pmpm-9mq7); Mermaid 11 asked for an earlier one. An image built before keeps the vulnerable version.

### Changed

- The documentation says that the [formulas of a Mermaid diagram](doc/diagrams.md#formulas-in-a-diagram), between `$$` and
  `$$`, are not shown in a document.
- The development requirements take `phil/block-editor-bundle` 0.2, the minor version released with it, and no earlier
  one.

## 0.1.5-alpha - 2026-12-26

### Changed

- Accepts `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.

### Security

- Requires `phil/svg-blocks` 0.1.5-alpha, its latest security release; earlier versions are no longer accepted. The key
  of a drawing no longer stands for markup the author of a document wrote. The drawings kept before are shown with
  their blocks' own rendering until each document is saved again or drawn anew.
- **Rebuild the image of the Mermaid service**: an image built before draws with the versions of its day. The image now
  takes Mermaid 11.16.1 at least, which fixes CVE-2026-71437, CVE-2026-50159, CVE-2026-41148 and CVE-2026-41159, from a
  lock file, on Node.js 24.24.0, a security release, with the Puppeteer 25 made for Debian's Chromium. It set no floor
  for Mermaid, and ran Node.js 22.11.0.
- The reason of a refused diagram no longer names files of the service when Mermaid's code is served by mermaid-cli.

## 0.1.4-alpha - 2026-12-18

### Security

- Reads the body of a preview no further than one byte past `preview.max_bytes`, and answers `413` from there: the
  whole body was read into memory before the limit was checked, so that a request of any size admitted upstream was
  held whole.
- Draws each Mermaid diagram in a browser context of its own, and closes only that context when the diagram overruns
  its deadline: the whole browser was closed, with the pages of the diagrams other authors were drawing beside it.

- Refuses `symfony/form`, `symfony/http-foundation` and `symfony/routing` before 8.2.2 when installed: the package runs
  them when the application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and
  `CVE-2026-149616`; `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/svg-sanitizer` 0.2.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/ujo` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/qr-code` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/svg-blocks` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/qr-code` 0.1.2-alpha, which checks the addresses of an email content with `phil/email-address`; earlier
  versions are no longer accepted.
- Requires `phil/svg-blocks` 0.1.2-alpha, which no longer accepts the versions of `phil/qr-code` before its security
  fix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/latex-mathml` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/svg-blocks` 0.1.1-alpha, which signs a drawing under a key HKDF derives from the secret, no longer
  under the secret itself; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-27

### Added

- The configuration: the signing secret, the level of the QR codes, the size of the charts, the limits of formulas
  and their budget of macros, the Mermaid service (address, timeout, background or not, documents), and the preview.
- Formulas drawn with every construction of `phil/latex-mathml`: macros, colours, links, boxes, equation numbers,
  rules and chemical notation.
- `StoredMarkupTypeExtension` and `StoredMarkupTransformer`: the blocks of the documents of `UjoType` and of the block
  editor's field drawn when submitted, the drawings a client sent dropped; `svg_blocks: false` turns it off.
- The `HtmlRenderer` of `phil/ujo-bundle` decorated to write the trusted drawings.
- `PreviewController` and `PreviewRequest`: the preview endpoint behind the stateless CSRF token `phil_svg_blocks`,
  its route, and the container stopped when the CSRF protection is off.
- The `preview` Stimulus controller, fetched when its element appears, its path given to AssetMapperBundle when it is
  enabled, with its pure modules tested under Node.
- The background pass: `RenderDeferredMarkup`, carrying the subject alone, its handler, `MarkupScheduler` and the
  `MarkupDocuments` port; without documents or a bus, the handler is removed before the compiler pass of
  `symfony/messenger` wires the handlers.
- The Mermaid service in `docker/mermaid`: its security review in `doc/diagrams.md`; a Dockerfile run as an
  unprivileged user that owns nothing, without install scripts; an HTTP server with a concurrency limit, a bounded
  queue, deadlines that close the browser, limits on the body, the code and the SVG, strict Mermaid whose directives
  cannot change its security, Chromium without any way out; and a compose file read-only, without capabilities, under
  the default seccomp profile, with limits of memory, CPU, processes and files, on a network without egress.
- The `<style>` of diagrams kept by the SVG sanitizer, its rules rewritten by `phil/css-sanitizer`.
- Unit, functional and Node tests.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
