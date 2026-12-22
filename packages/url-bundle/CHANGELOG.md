# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/url-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Added

- `link_tag()` writes the international kind of a web address in `data-url-type`, `youtube` or `mastodon`, the value
  of its `KnownUrlType`, which the `social.css` of `phil/ux-css` paints the icon of in the colour of the brand; a
  website, an e-mail address or a phone number carries none.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Added

- `LinkType`, the field of a link as an editor sets it, to and from a `Link`: a web address, an e-mail address, a phone
  number, a text message, or a kind of the application's — a page, a file — by a service implementing `LinkKind`;
  its text, a new window, a title, a name for screen readers, a download and an anchor. `link_tag()` writes it as a
  whole `<a>` tag, every attribute escaped, `rel="noopener noreferrer"` with a new window.
- `phil_url.trusted_origins` and the service `TrustedRedirects`: a form redirects only to the site's own pages and to
  these origins.
- `phil_url.locale_origins`, the service `LocaleOrigins` and `canonical_url()`: a page's canonical address on the
  domain of its language, whatever domain served it.
- `campaign_url`, the site's own links tagged with the `utm_*` parameters of a campaign.
- `phil_url.public_suffix_list` and the service `PublicSuffixList`, from the list the application keeps up to date.
- The option `strip_tracking` of `TypedUrlType`, `phil_url.link.strip_tracking` and `phil_url.tracking_parameters`:
  the tracking parameters taken out of the addresses kept.

### Changed

- Requires `phil/url` 0.3, the minor version released with it, and no earlier one.
- Accepts `phil/enums` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.2.1-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/form` and `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form`
  `CVE-2026-151734` and `CVE-2026-149616`; `symfony/validator` `CVE-2026-151738` (high).

## 0.2.0-alpha - 2026-12-01

### Added

- A property typed `Url` maps to `phil_url`, so that its `#[ORM\Column]` names no type: the bundle adds its class to the
  shared typed field mapper `phil.doctrine.typed_field_mapper`, chained after the application's, once the type is
  registered. A column that names its `type` keeps it.

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.1.3-alpha - 2026-11-18

### Added

- The configuration key `phil_url.column_type`, `null` by default: `null` registers the column type `phil_url` when
  `doctrine/dbal` and DoctrineBundle are installed, `true` requires them and refuses to build the container, naming the
  missing package, when one is absent, `false` never registers it.

### Fixed

- The bundle boots without `doctrine/dbal`: `PhilUrlBundle::boot()` and `shutdown()` touch `UrlColumnType` only when
  that package is installed, and the column type is registered only then. `doctrine/dbal` stays a suggestion.

## 0.1.2-alpha - 2026-11-15

### Fixed

- `PhilUrlBundle::shutdown()` sets `UrlColumnType::allowLocalhost()` back to `false`: a kernel booted after one that
  allowed `localhost`, or a test that runs after it in the same process, no longer inherits its switch.

## 0.1.1-alpha - 2026-11-11

### Added

- The configuration key `phil_url.allow_localhost`, `false` by default, also a container parameter: `true`, in
  development and tests, lets `TypedUrlType`, `UrlOfTypeValidator`, `UrlColumnType` and `UrlExtension` read
  `localhost` and the names under `.localhost`; an IP address and any other single name stay refused. Each takes it as
  `allowLocalhost`, `TypedUrlTransformer` too; `UrlColumnType::allowLocalhost()` is set when the bundle boots.

### Changed

- The package requires `phil/url` 0.1.3, which refuses the names under `.localhost` unless allowed.

## 0.1.0-alpha - 2026-11-11

### Added

- `AcceptedUrlTypes`, the accepted kinds as enum sets.
- `UrlColumnType` (`phil_url`).
- `PhilUrlBundle`, extension alias `phil_url`.
- `UrlExtension`.
- `TypedUrlType` and `TypedUrlTransformer`.
- `UrlOfType`, whose `@param` names the `EnumSet` it accepts, and its validator.
- The messages in English and French, in `translations/`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
