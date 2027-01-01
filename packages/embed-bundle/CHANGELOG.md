# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/embed-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.8-alpha.

### Changed

- The documentation shows the plain link to offer beside the code, for a forum that removes `<phil-embed>`.

### Fixed

- `<phil-embed>` shows its link again when it is taken out of the page and put back, or copied as Turbo does: when the
  new frame did not answer, nothing was left to follow.

## 0.1.7-alpha - 2026-12-26

### Fixed

- A first key whose identifier is made of digits alone, as the `1` of the recipe and the README, signs the tokens: every
  page of the site answered 500. Existing configurations need no change.

### Security

- With `phil/browser-security-bundle`, a valid token let any site frame the page when no content security policy was
  enforced: a policy only reported, none at all, a route that disables it, or a policy a controller writes without
  `frame-ancestors`. The response now also carries a `Content-Security-Policy` header of its own, with `frame-ancestors`
  alone: the token's origin, or `'none'` for a token that is refused. A response may thus send two such headers, which
  the browser enforces both.

## 0.1.6-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.5-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.4-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/browser-security-bundle` 0.3, the minor version published on 2026-12-11, and
  no earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.

## 0.1.3-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-25

### Changed

- `SigningKey` holds its key in `$bytes`, and `SigningKey::of()` names its second parameter `$bytes`: code that
  reads `$key->secret` reads `$key->bytes`. The configuration keeps `keys[].secret`.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- The development requirements accept `phil/browser-security-bundle` 0.2, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- Requires the latest minor of each dependency (`twig/twig` 3.31).

### Security

- The Flex recipe wrote into `.env` an example value of `EMBED_KEY` long enough to pass the rule of 32 bytes: a site
  that kept it signed its embed tokens with a secret known to everyone. The recipe writes the variable empty, with a
  comment on how to fill it, and `SigningKey::of()` refuses a secret that begins with `change-me` or `changeme`, as it
  refuses one shorter than 32 bytes.

## 0.1.0-alpha - 2026-11-13

### Added

- Embeds declared in the configuration: their allowed origins, their themes, their default theme, the lifetime of their
  tokens.
- `Origin`: an origin read by `phil/url`, without path, query nor fragment, `localhost` only when allowed.
- `EmbedTokenCodec`: tokens `pe1.hs256.<key>.<claims>.<signature>`, the format and the algorithm named and signed, an
  ordered list of keys — the first signs, all verify —, bounded and compared in constant time.
- `EmbedTokens`: a token issued for one origin, read back into the context of a request, the theme of the page, of the
  token or by default.
- `EmbedRequestListener`: the page of an embed, by its route's `_embed` default or `#[Embeddable]`, framed by the token's
  origin alone, by none for a token that is not valid, untouched without one.
- `FramingPolicy`, with `BrowserSecurityFraming` through `phil/browser-security-bundle`, chosen once every bundle is
  loaded, and `HeaderFraming` in a header of its own.
- `EmbedMessage`: the frame protocol's reference, its fixtures shared with the JavaScript.
- `<phil-embed>`: the frame at the height of its content, the theme sent to it, messages read from its frame and its
  origin alone, the link kept without JavaScript or when the frame is refused.
- The `frame` controller: readiness, height and theme inside the frame, posted to and read from the token's origin
  alone.
- `EmbedCodes`, `phil_embed_code()` and `phil:embed:token`: the code a partner pastes, and a token from the console.
- `EmbedScriptController`: the element and the protocol's module under stable addresses, readable across origins.
- `RemoteCommentThreads`: the port of comments carried by another site's forum.
- Fuzz targets for the token decoder and the frame protocol.
- The Flex recipe in `recipe/0.1`: the bundle, a key from the environment and the script's route.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
