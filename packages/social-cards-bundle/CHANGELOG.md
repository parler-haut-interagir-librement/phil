# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/social-cards-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.10-alpha.

### Changed

- The development requirements accept `phil/media-bundle` 0.9, the minor version its main branch opens, as well as 0.8.

### Security

- Refuses `phil/http-cache-tags-bundle` before 0.3 when installed: earlier versions could leave in a shared cache a page
  that shows a fragment not to be kept.

## 0.1.9-alpha - 2026-12-26

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- Refuses `phil/media-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- Requires `phil/social-cards` 0.1.4-alpha, its latest security release; earlier versions are no longer accepted. The
  preview of a link no longer dies on a page of a few KiB whose tree would take hundreds of MiB.

## 0.1.8-alpha - 2026-12-22

### Changed

- The development requirements take `phil/http-cache-tags-bundle` 0.2 and `phil/media-bundle` 0.7, the minor versions
  published on 2026-12-18, and no earlier ones.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.7-alpha - 2026-12-18

### Security

- Refuses `symfony/security-core` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.1.6-alpha - 2026-12-16

### Changed

- The development requirements accept `phil/media-bundle` 0.6, the minor version its main branch opens, as well as
  0.4 and 0.5.
- Requires `phil/safe-http` 0.5, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Changed

- Requires `phil/safe-http` 0.3.0-alpha, released beside this version; earlier versions are no longer accepted.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements accept `phil/media-bundle` 0.5, the minor version of its main branch, as well as 0.4.

## 0.1.4-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/media-bundle` 0.3, the minor version of its main branch and no earlier one,
  so that the package installs on its own beside that bundle.

### Security

- Requires `phil/social-cards` 0.1.2-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.

## 0.1.3-alpha - 2026-11-29

### Security

- `LinkPreviewController` asks the authorization checker for `preview.access`, `IS_AUTHENTICATED` by default, before
  it reads the address, and answers `403` otherwise: the endpoint of pasted links, which fetches pages of other sites,
  no longer serves a visitor who is not signed in when its route is imported outside the members' firewall. Without
  `symfony/security-core` and its authorization checker the endpoint is refused to everyone; a null `preview.access`
  opens it to every visitor.

## 0.1.2-alpha - 2026-11-25

### Changed

- Requires the latest minor of each dependency (`twig/twig` 3.31, `phil/safe-http` 0.2, `symfony/cache-contracts` 3.8,
  `symfony/service-contracts` 3.8), and of each development requirement (`symfony/ux-twig-component` 3.8,
  `symfony/http-client-contracts` 3.8).

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-20

The cards can be drawn by ImageMagick, a message keeps the link preview its author
chose, and `phil/media-bundle` 0.2 and `phil/safe-http` 0.2 are accepted. A patch version and not a minor one: the
configuration of 0.1.0 keeps its meaning, and the floor of `phil/social-cards` moves within 0.1.

### Added

- `cards.renderer`: `gd`, the default, or `imagick`, the cards drawn by `ImagickCardRenderer` of phil/social-cards —
  the text of Arabic, Hebrew and the scripts of India shaped when ImageMagick is built with libraqm —, refused when the
  container is built without the imagick extension; the service `Phil\SocialCards\Contract\CardRenderer`, an alias of
  the renderer picked, which `CardGenerator` takes. `ext-imagick` is suggested.
- `LinkPreviews::forMessage()`: the preview a message keeps from its text and the link its author chose — the first
  link when no choice is sent, none when the preview was removed, and only a link the text holds.

### Changed

- `phil/media-bundle` 0.2 and `phil/safe-http` 0.2 are accepted beside 0.1.
- The `link-preview` Stimulus controller enables its `field` target when it connects: rendered `disabled`, the field
  is sent only with the script, so that a form sent without it keeps the preview of the first link.
- It requires `phil/social-cards` 0.1.1 or later, whose `ImagickCardRenderer` the renderer `imagick` uses.

## 0.1.0-alpha - 2026-11-12

### Added

- `PhilSocialCardsBundle` and the `phil_social_cards` configuration: `site_name`, `locale`, `twitter_site`,
  `fediverse_creator`, `default_image`, `cards` (`enabled`, `directory`, `cache_max_age`, `async`,
  `default_template`, `templates`) and `preview` (`enabled`, `timeout`, `max_duration`, `max_bytes`, `max_redirects`,
  `cache_ttl`, `user_agent` on one line, `limiter`); locales, handles, the default image and the shape of each
  template checked when the container is built.
- `SharePage`, the values the request sets, reset between requests; `ShareMetadataSource`, autoconfigured, the values
  of the application's models; `ShareMetadataFactory`, the four layers of a page's metadata, its address and locale
  from the request, a medium of phil/media-bundle as its image, else its card.
- `social_meta()` and `social_page()`, in `SocialMetaExtension`.
- `CardTemplates`, read once per process; `CardRequest` and `CardRequestStore`, what a card is drawn from, kept as JSON
  by `DirectoryCardRequestStore`; `SocialCards`, the fingerprint of a page's card, queued the first time, drawn by a
  worker or by the first request for it.
- `SocialCardController`: `/social-cards/{fingerprint}.png`, in `config/routes.php`, `public` and `immutable` for
  `cache_max_age`, with the fingerprint as `ETag` and a `304`; tagged `social-card` and `social-card:<fingerprint>`
  with phil/http-cache-tags-bundle.
- `CardQueue`, `MessengerCardQueue`, `GenerateSocialCard` — the fingerprint alone — and `GenerateSocialCardHandler`,
  with Messenger.
- `PageFetcher` and `GuardedPageFetcher`: the head of a page through phil/safe-http — addresses of host names only,
  `NoPrivateNetworkHttpClient` at the first request and at each redirect, bounded redirects, time and bytes —, only a
  `200` answer of HTML, read up to the end of its head; the client is the service `phil_social_cards.safe_http_client`.
  `LinkPreviews`, the previews kept in `cache.app`, a dead link kept as nothing; `firstIn()`, the preview of the first
  link of a text.
- The `PhilSocialCards:LinkPreview` component, its image lazy and without a referrer; `snapshot`, a preview kept with a
  message, shown without fetching; no link for an address that cannot be fetched.
- `LinkPreviewController`: `/social-cards/link-preview`, in `config/link_preview_routes.php`, the preview of a pasted
  link as JSON, `204`, `400` or `429` behind the rate limiter of `preview.limiter`, `private`.
- The `link-preview` Stimulus controller, in `assets/`: the preview of the first link of a text, built from text nodes,
  its address in a hidden field, removable by its author.
- `phil:social-cards:check`: a path of the application rendered, or an address fetched through the guarded fetcher,
  its tags listed and checked, a failure on an error.
- `RequiredServicesPass`: the queue without a message bus, the images of media without their extension, left out.
- The documentation in `doc/`, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
