# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/qr-menu` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.1-alpha - 2026-12-16

### Changed

- Requires `phil/money` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/qr-code` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-11

### Added

- `Menu`: a menu in one language, always valid — section and item ids unique, every price in one currency, at most
  100 sections and 1000 items —; finding items, selling one out or hiding it with `withAvailability()`, and
  `listed()`, the menu the guests read.
- `MenuSection`, `MenuItem` and `Variant`: headings, items with their description, allergens and diets, and the
  variants of an item, each priced on its own with `phil/money`.
- `Allergen`, the fourteen allergens of EU Regulation 1169/2011, which cover those of Health Canada; `Diet`, six
  diets, each a schema.org `RestrictedDiet`; `Availability`: available, sold out or hidden.
- `MenuJson`: the stored form of a menu, strict, prices as decimal strings, each error with its place.
- `MenuHtml`: the menu as a page read in order by keyboard and screen reader, without a script; sold-out items
  named so and marked `isSoldOut`; allergens and diets in words.
- `Wording`: the words around the menu's texts, in English and in French, or the application's own.
- `MenuJsonLd`: the menu as a schema.org `Menu`, escaped for its script element.
- `Spot`: a table or a counter under a token drawn at random, and the address of its menu.
- `MenuQr`: the code of a spot, drawn by `phil/qr-code`, and its printed card with the address written out.
- `QrMenuException`, `InvalidMenu`, which names the place, and `UnknownItem`.
- The fuzz target `qr-menu-json`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
