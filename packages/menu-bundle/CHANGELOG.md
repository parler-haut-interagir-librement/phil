# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/menu-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.6-alpha.

If your application overrides `menu.html.twig` or `cards.html.twig`, copy the name of the `<nav>` and the cards without
a link.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The menu's `<nav>` has a name for screen readers. A card shows its date without a count, and one that leads nowhere is
  no longer a link to `#`: it is a `<div>`.
- The key of an item and the name of an attribute no longer accept a line feed at their end.
- Of several items of the visitor's route, only those with the most parameters are current; the breadcrumb leads to
  them.
- A menu read in a fragment marks the page the visitor is on, and no longer leaves its breadcrumb to the whole page:
  Twig reads the main request.

## 0.1.5-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.

## 0.1.2-alpha - 2026-12-02

### Changed

- The development requirements ask for the latest minor of each dependency (`twig/twig` 3.31,
  `symfony/translation-contracts` 3.8).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Fixed

- The labels that follow a count (`menu.count`, `menu.new`) are ICU messages of the catalogue `phil_menu+intl-icu`,
  given `{count}`: a count of 0 no longer makes the translator throw an `InvalidArgumentException`, which answered 500,
  and French puts 0 and a fraction in the singular, as its plural rules ask. A number is printed in the format of the
  locale (`1,000,000`, `1 000 000`). An application that overrides one of these keys moves it to its own
  `phil_menu+intl-icu` catalogue, in ICU MessageFormat. Each plural names the category `one` beside its exact `=1`, as
  the plural rules of English and French ask for whole numbers.

## 0.1.1-alpha - 2026-11-11

### Security

- `MenuItem::withUrl()` refuses an address with a backslash, which a browser reads as a slash: `/\evil.example` and
  `\\evil.example`, taken for paths of the site, led to evil.example. An address of the web, `http:`, `https:` or
  `//`, is read by `phil/url`: one with a user name or a password, `https://example.com@evil.example/`, whose label
  says example.com, or whose host is an IP address, is refused.

### Added

- The configuration key `allow_localhost`, `false` by default, also the container parameter
  `phil_menu.allow_localhost`, and `MenuItem::withUrl($url, allowLocalhost: true)`: in development and tests, an
  address on `localhost` or under `.localhost` is taken; an IP address stays refused.

### Changed

- `Menus` reads the path of an address of the site and the visitor's path by `phil/url`, no longer by `parse_url()`:
  `/games/rules/../about`, `/games/%2e%2e/about` and `/jeux/thé` are current at `/games/about`, `/about` and
  `/jeux/th%C3%A9`, the pages a browser asks for.
- The package requires `phil/url` 0.1.3 and `symfony/config` 8.2, for its configuration key.

## 0.1.0-alpha - 2026-11-11

### Added

- `MenuItem`: `map()` passes on an item whose children come back the same as it is, and checks the keys of the
  children only when one of them is renamed; `withUrl()` refuses an address with a scheme other than `http`,
  `https`, `mailto` and `tel`, such as `javascript:`, and one with a space or a control character;
  `withAttribute()` refuses a name that is not an attribute name or that starts with `on`, as event handlers do.
- `Menu`, `InvalidMenu`; `MenuBuilder`, `MenuDecorator`, `MenuContext`; `Menus`, which parses an address once to
  tell the current item.
- `PhilMenuBundle`, extension alias `phil_menu`.
- `MenuExtension`, which takes the translator and the URL generator, wired from the `translator` and `router`
  services when the application has them, and builds and decorates a menu once per request and name.
- `BreadcrumbSchema` and the Twig function `menu_breadcrumb_schema`: the breadcrumb as a schema.org
  `BreadcrumbList`, each item named by its translated label, an item with a route given its absolute URL, and an
  address on the site the request's scheme and host.
- The templates `menu.html.twig`, whose ancestors of the current item get `data-active-trail`, `breadcrumb.html.twig`
  and `cards.html.twig`; their labels in English and French.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
