# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/well-known-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Changed

- The development requirements take `phil/monitoring-bundle` 0.5, the minor version published on 2026-12-18, and no
  earlier one.
- The development requirements accept `phil/monitoring-bundle` 0.7, the minor version its main branch opens, as well
  as 0.6.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.

## 0.2.0-alpha - 2026-12-15

### Added

- `/.well-known/tdmrep.json` (W3C TDMRep, final report of 2024-05-10), off by default: the `tdmrep` section lists the
  rules of the site in their order, each a path pattern, whether it reserves the text and data mining of the matching
  paths, AI training among it, and the `https://` URL of the TDM policy under which mining may be licensed. A location
  that is not a path pattern, a policy that is not an `https://` URL or given to a rule that reserves nothing, and two
  rules of one location fail the container build (`TdmRep`, `TdmRepRule`).
- The `tdmrep-rules` fuzz target: the rules are refused, or written as a JSON array of exactly the rules given.

### Changed

- Accepts `phil/monitoring-bundle` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.3-alpha - 2026-12-11

### Added

- The `mta-sts-policy` and `security-txt-comments` fuzz targets: an `MtaStsPolicy` is refused or written as a file of
  exactly its lines that reads back to itself; the comments of `security.txt` are refused or each written on a line of
  its own, without adding a line or a field.

### Security

- A comment of `security.txt` also refuses the C1 control characters, among them NEL (U+0085), and the line and
  paragraph separators (U+2028, U+2029): some readers take them for the end of a line, after which a comment could
  write a field of its own.

## 0.1.2-alpha - 2026-12-08

### Added

- `security.txt` writes the ten fields of the IANA registry of security.txt fields: `CSAF`, `https://` URLs of a
  `provider-metadata.json` (OASIS CSAF 2.0), and `Bug-Bounty`, `True` or `False`, after those of RFC 9116, from the
  `csaf` and `bug_bounty` options. `SecurityTxt::FIELDS` lists them; a test fails when the registry holds a field the
  bundle does not write.
- `security_txt.comments`: lines written first, each after a `#`, before the signature when the file is signed; a
  comment with a control character, or that is not UTF-8, is refused.
- `mta-sts.txt` (RFC 8461): the `mta_sts` section, off by default, with `mode` (`testing` by default), `mx` and
  `max_age`, checked when the container is built; `MtaStsPolicy`.

### Changed

- The `security.txt` given an `expires` date already past is refused at the time of Symfony's `Clock::get()`, no longer
  of the system's: a test that freezes the clock freezes the check too. `symfony/clock` is required.

### Security

- `WebFingerDescriptor` refuses properties not keyed by a URI without naming its subject, most often an account,
  `acct:name@host`, in the message, which may reach a log.

## 0.1.1-alpha - 2026-11-24

`/.well-known/gpc.json`, served while phil/privacy-bundle is registered. See
[gpc.json](doc/documents.md#gpcjson).

### Added

- `gpc.json` (W3C, Global Privacy Control): the `gpc` section, on by default, with `last_update`, an RFC 3339 full-date
  checked when the container is built; `{"gpc":true,"lastUpdate":"…"}` as `application/json` with CORS, served once
  `last_update` is given and only while the kernel registers phil/privacy-bundle, which honours the signal, detected
  among `kernel.bundles` without requiring it. `GpcSupport` and `WellKnownServices::PRIVACY_BUNDLE`.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilWellKnownBundle` and the `phil_well_known` configuration: `cache_max_age` and one section per document, each
  off until it is turned on. A value a document could not serve is refused when the container is built.
- `WellKnownController`: every document from one controller, with `X-Robots-Tag: noindex`; a successful answer that
  sets no cache of its own is `public` for `cache_max_age` seconds, carries an `ETag` and answers `304` to a request
  that holds it.
- `WellKnownRouteLoader` and `config/routes.php`: one exact route per document, `GET` and `HEAD`, stateless, loaded
  again when the documents change.
- `WellKnownDocument`, `#[AsWellKnownDocument]` and the `phil_well_known.document` tag, with a `path` under
  `/.well-known/` or absolute and an optional `route`; `WellKnownPass` refuses a bad path, a path or a route served
  twice, and a class that is not a document. `WellKnownPath` checks the paths.
- `security.txt` (RFC 9116): `SecurityTxt`, with `Contact` and `Expires` required, `Encryption`, `Acknowledgments`,
  `Preferred-Languages`, `Canonical`, `Policy` and `Hiring`, each value checked against its field; an `Expires` in the
  past refused when the container is built. `SecurityTxtSigner`, the port of an OpenPGP cleartext signature.
  `SecurityTxtExpiryCheck`, registered with phil/monitoring-bundle: its `security_txt` health check is degraded from
  `security_txt.expiry_warning_days` days before `Expires`, 30 by default, and down once the date has passed.
- `change-password`: a `302` to a route, with its parameters, or to an `https://` URL or a path.
- WebFinger (RFC 7033): `WebFingerQuery`, read from the raw query string with its repeated `rel`, and bounded;
  `WebFingerResource`, `acct:` and `https:` URIs; `WebFingerDescriptor` and `WebFingerLink`, written as JRD;
  `WebFingerResolver`, autoconfigured after the `StaticWebFingerResolver` of `webfinger.resources`; `WebFinger`, which
  merges the descriptors and filters the links. `400` for a bad query, `404` with an empty body for a resource no
  resolver knows; CORS on every answer. A fuzz target for the query reader.
- NodeInfo 2.1: `NodeInfo`, `NodeInfoSoftware` and `NodeInfoUsage`, the protocols and services of the 2.1 schema;
  `NodeInfoProvider` and `ConfiguredNodeInfoProvider`; the discovery document at `/.well-known/nodeinfo` and the
  document at `nodeinfo.path`.
- `did.json` for `did:web`, from the configuration or a JSON file, served as `application/did+json` or
  `application/did+ld+json`; `did-configuration.json` with JWT or JSON-LD linked DIDs, from the configuration or files;
  `atproto-did`, the site's DID or the DID of each host; `Did`, which checks the syntax.
- `apple-app-site-association` and `assetlinks.json`, from Android apps with their fingerprints and from statements.
- `documents`: fixed documents of the configuration, from a string or a file, with their media type and CORS.
- `InvalidValue` and `WellKnownException`.
- `WebFingerBench`: a WebFinger query among 1,000 accounts, an unknown one, and a fixed document.
- The documentation in `doc/`, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
