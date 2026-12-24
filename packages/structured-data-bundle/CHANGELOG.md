# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/structured-data-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Security

- Refuses `phil/social-cards` before 0.1.4-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.2.1-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Security

- `PageStructuredData::describe()` adds the nodes of a record drawn from its approved revision, by
  `ApprovedRevision` of phil/structured-data: a draft never reaches the JSON-LD of a page. `preview()` marks a page
  that previews a draft: it prints no structured data at all, whatever its parts added.

### Added

- `phil:structured-data:check` follows each issue of a rule taken from Google with the address of Google's page; its
  JSON report gives it as `documentation`.

### Changed

- Requires `phil/structured-data` 0.1.2, for `ApprovedRevision`.
- Accepts `phil/structured-data` 0.2, the minor version its main branch opens, as well as 0.1.2.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/browser-security-bundle` 0.3, the minor version published on 2026-12-11, and
  no earlier one.

### Security

- Requires `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603`
  (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`.

## 0.1.2-alpha - 2026-12-01

### Security

- Requires `phil/structured-data` 0.1.1-alpha, which reads an address property as a browser does, so that a user name no
  longer passes for the host; earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-27

### Changed

- `ContentSecurityPolicyNonce` gives no nonce when each policy phil/browser-security-bundle sends is declared with
  `nonces: false`: the next `ScriptNonceProvider` is asked, and the script element of a page served under such a
  policy carries no `nonce` attribute.
- The development requirements accept `phil/browser-security-bundle` 0.2, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- Requires the latest minor of each dependency (`symfony/service-contracts` 3.8), and of each development requirement
  (`twig/twig` 3.31, `symfony/http-client-contracts` 3.8).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.1.0-alpha - 2026-11-12

### Added

- The option `allow_localhost`, `false` by default, also the container parameter
  `phil_structured_data.allow_localhost`: `true`, in development and tests, lets the factories of `Schema` (set when
  the bundle boots), the nodes of the configuration built with the container, its addresses, and the validator of
  `phil:structured-data:check` take an address on `localhost` or under `.localhost`.
- The addresses of the configuration read by `phil/url`: an address with a user name or a password, or on an IP
  address, is refused, and an international host accepted.
- `PageStructuredData`, the `NodeCollector` of the current page: the nodes added by controllers, templates and
  packages, those of the providers and of the `CollectStructuredData` listeners asked once per page, held by the main
  request so that a fragment adds to its page, reset by the kernel between requests; `about()`, `indexing()` and
  `isPrintable()`, the reach of the records the page shows and of the `Indexing` its request carries, read from
  phil/indexing-consent.
- `StructuredDataProvider`, autoconfigured, run after the nodes of the configuration; `PageContext`, the addresses,
  language and request of the page, with its stable identifiers; the event `CollectStructuredData`.
- `DefaultNodes`: the site as a `WebSite` with its search, its owner as an `Organization` or one of its kinds with its
  address and profiles, and each page as a `WebPage` part of the site, built by `Schema` once when the container is
  built.
- `MenuBreadcrumbProvider`: the breadcrumb of a phil/menu-bundle menu as the page's `BreadcrumbList`, built by
  `Schema`, referred to by its `WebPage`.
- `PageShareMetadata`: the title, description and image of phil/social-cards-bundle read from the graph of the page,
  whose providers are asked once.
- `StructuredDataExtension`: the Twig functions `structured_data()`, one script element with the nonce given or that
  of a `ScriptNonceProvider`, nothing for a page that shows a record withdrawn from search engines,
  `structured_data_add()` and `structured_data_about()`; `RequestAttributeNonce`, the nonce held by an attribute of
  the request; `ContentSecurityPolicyNonce`, the script nonce of phil/browser-security-bundle's policy.
- `CheckStructuredDataCommand`, `phil:structured-data:check`: the JSON-LD of a page at its address or in a file,
  bounded in size and time, reported as text or JSON, failing on an error or, with `--strict`, a warning.
- `PhilStructuredDataBundle`, extension alias `phil_structured_data`, keys `base_url`, `language`,
  `request_language`, `website`, `organization`, `web_page`, `breadcrumb`, `nonce` (`request_attribute`,
  `content_security_policy`) and `check`, each address, language and node of the configuration checked when the
  container is built.
- The documentation in `doc/`, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
