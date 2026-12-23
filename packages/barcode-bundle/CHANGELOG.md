# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/barcode-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.2-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/barcode` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/validator` `CVE-2026-151738` (high).

## 0.1.0-alpha - 2026-12-08

### Added

- `PhilBarcodeBundle` and its configuration `phil_barcode`: the module width, bar height, quiet zones, legend, font
  size and colours of every code; the prefix, suffix, stand-in for the group separator and suffix key of the handheld
  scanners, and whether the camera is offered.
- `Barcodes`, the service `phil_barcode.barcodes`: a code as SVG with the configured options, each overridable for one
  code, and a scan read with the configured scanner.
- `barcode()` in Twig, as a function and a filter, and `barcode_scanner()`, the scanner field with its label, its
  camera button and its live region, in `templates/scanner.html.twig`.
- The constraints `Gtin`, `Upc`, `Code128` and `Gs1`, with their validators, codes and French messages.
- The Stimulus controller `phil--barcode-bundle--scanner`: a handheld scanner read as a keyboard, the camera through
  the browser's Barcode Detection API where it exists, each code put in the field, announced and dispatched, the form
  sent on demand, Escape and the button stopping the camera.
- The Flex recipe, in `recipe/0.1`.
- The browser suite, in `tests/Browser`: the codes and the scanner field at 375 pixels wide, checked by axe-core, and a
  code typed as a scanner types it, read by the controller.
- The documentation in `doc/`: installation, configuration, Twig, validation, scanner field, extension points, testing
  and reference.
- `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`, each with its French twin beside it.
