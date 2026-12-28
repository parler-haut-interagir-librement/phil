# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/qr-code-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles, and versions follow
[Semantic Versioning](https://semver.org/).

## Unreleased

The next version is 0.1.7-alpha.

### Security

- Refuses `phil/svg-blocks-bundle` before 0.1.6-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.1.6-alpha - 2026-12-26

### Security

- Refuses `phil/svg-blocks` and `phil/svg-blocks-bundle` before 0.1.5-alpha, their latest security releases, when
  installed; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/qr-code` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/qr-code` 0.1.2-alpha, which checks the addresses of an email content with `phil/email-address`; earlier
  versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`twig/twig` 3.31), and of each development requirement
  (`symfony/ux-twig-component` 3.8).

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- The addresses of the images were signed by a `UriSigner` under the secret itself, as the `uri_signer` of
  FrameworkBundle signs the fragments: a signature made for one could pass for the other. `QrCodeUriSigner` builds the
  signer under a key derived by HKDF-SHA256 under `phil_qr_code.image_url`. An image address signed before the update
  stops working: render the page again.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilQrCodeBundle` and the `phil_qr_code` configuration: `error_correction`, `quiet_zone`, `dark`, `light`, `size`,
  `png_scale`, `eci`, `kanji`, `max_bytes`, `logos` (`path`, `zone`) and `route` (`enabled`, `cache_max_age`), each
  checked when the container is built.
- `QrCodes`: a text, a typed content or its array encoded with the defaults and drawn as SVG, PNG or a `data:` URI,
  each call overriding `level`, `quiet_zone`, `dark`, `light`, `size`, `scale`, `logo` and `title`; the payload
  bounded by `max_bytes`; `QrCodeDefaults` and `Logos`, the logos named by the configuration, read once.
- `ContentFactory`: the typed contents from arrays — `url`, `email`, `phone`, `sms`, `geo`, `wifi`, `mecard`, `vcard`,
  `event` —, their keys and the types of their values checked.
- `qr_code()` as a function and a filter, inline SVG or a `data:` URI of SVG or PNG; `qr_code_label()`; `qr_code_url()`.
- `<twig:PhilQrCode:QrCode>`: the code in a `<figure>`, what it holds in its `<figcaption>`, a link for a web address,
  the image named by `alt` or hidden behind the caption.
- `QrCodeController` and `QrCodeUrls`: `/qr-code.svg` and `/qr-code.png` in `config/routes.php`, at addresses signed
  with the application's secret, `public` and `immutable` for `cache_max_age`, an `ETag` and a `304`, `nosniff` and a
  policy that runs nothing; an address not signed is not found.
- `QrCodeBlockRenderer` and `SvgBlocksPass`: the `qrCode` blocks of UJO (Universal JSON Output) documents drawn with
  the defaults of the bundle for phil/svg-blocks-bundle; an optional integration, registered only when phil/svg-blocks
  is installed and only suggested.
- `PdfQrCodes`: codes drawn in PDF documents of phil/paged-media, one rectangle a run of dark modules, a PNG or JPEG
  logo fitted in its zone; an optional integration, registered only when phil/paged-media is installed and only
  suggested.
- Unit and functional tests, those of the optional integrations skipped with their reason when their package is
  absent; the documentation in `doc/`, one file per topic, indexed by the README;
  `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
