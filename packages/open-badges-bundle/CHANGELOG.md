# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/open-badges-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/open-badges.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- The option `public_origin`, the canonical address of the site in the URLs that credentials sign; by default, the
  origin of `issuer.id`. `Infrastructure\Routing\PublicOrigin` generates them.
- `CheckResult::$message` and `$parameters`, the translation key of a refusal of the verification page and its
  parameters. A template that overrides the page and shows `result.reason` keeps the English text.

### Changed

- `StatusListUrls` and the `id` of the status lists served name the canonical address of the site instead of the host of
  the request. If credentials were signed on another address of the site, set `public_origin` to it: a verifier may
  require that the `id` of the list be the URL written in the credential.
- The development requirements accept `phil/rate-limit-bundle` 0.4, the minor version its main branch opens, as well as
  0.3.3.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Fixed

- The verification page says in French, on a French page, that nothing was given, that the image holds no credential, or
  that a file or a text is too large: these four refusals were always in English.

### Security

- The address of the status list signed in a credential no longer comes from the `Host` header of the request. On a site
  that does not set `framework.trusted_hosts`, a forged host was signed in the credential, whose revocation was then
  read at that address.
- Requires `phil/open-badges` 0.7.0-alpha, its latest security release; earlier versions are no longer accepted. The
  verification page and the verifier refuse a document secured with a Data Integrity proof whose keys could say
  something else than what its issuer signed: a context written in the document, `@id` beside `id`, or a known property
  under its full IRI, which showed a revoked badge as valid. The [upgrade notes](UPGRADE.md) give the steps for an
  application that has terms of its own.

## 0.1.11-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.10-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Requires `phil/open-badges` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.9-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/open-badges` 0.5.2-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.8-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.7-alpha - 2026-12-08

### Security

- Requires `phil/open-badges` 0.5.0-alpha, which requires `web-token/jwt-library` 4.3.1 or later, the release that fixes
  three advisories; earlier versions are no longer accepted.

### Changed

- `key.algorithm` takes `Ed25519`, its new default, or `RS256`; `EdDSA`, the name RFC 9864 deprecates, is still read as
  `Ed25519`, so existing configurations keep working. With `phil/open-badges` 0.5.0-alpha, the issuer's Ed25519 key
  signs its tokens with the `alg` `Ed25519`, and the key set publishes it with that `alg`. Data Integrity proofs ask
  for an Ed25519 key.
- Requires `phil/safe-http` 0.3.0-alpha and `phil/url` 0.1.6-alpha, released beside this version; earlier versions are
  no longer accepted.

## 0.1.6-alpha - 2026-12-01

### Changed

- The development requirements take `phil/rate-limit-bundle` 0.2, whose listener still reads the route default
  `_rate_limit` the verification page sets.

### Security

- Requires `phil/open-badges` 0.4.1-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.4-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`twig/twig` 3.31, `phil/open-badges` 0.4, `phil/safe-http` 0.2,
  `symfony/cache-contracts` 3.8).

## 0.1.3-alpha - 2026-11-18

### Changed

- It accepts `phil/open-badges` 0.4 beside 0.2 and 0.3.

### Security

- `RemoteVerificationMethods` reads an issuer's profile only when the address it ends at, after its redirects, is still
  HTTPS: a redirect to plain HTTP let anyone on the network substitute the profile and its keys.

## 0.1.2-alpha - 2026-11-17

### Changed

- It accepts `phil/open-badges` 0.3 beside 0.2.

## 0.1.1-alpha - 2026-11-15

### Changed

- `phil/open-badges` 0.2 required: the issuer's key signs and other issuers' keys verify through
  `web-token/jwt-library`; the configuration, the services and the routes are the same.

## 0.1.0-alpha - 2026-11-14

### Added

- The configuration `phil_open_badges`: the issuer's profile, checked when the container is built; its key, an
  Ed25519 seed or an RSA key in PEM read from a secret when first used; how its credentials are secured; the trusted
  keys of other issuers; the status lists; the verification page; the reading of other issuers' profiles. Registered
  without its issuer and key, the bundle stops the build and names the options missing; the issuer's addresses are
  read by `phil/url`, `localhost` refused unless `allow_localhost` is true.
- The services of `phil/open-badges`, configured: the issuer, its signer, `CredentialIssuer`, `EndorsementIssuer`,
  `ClrIssuer`, `StatusListIssuer`, `JwtSigner`, `EddsaRdfc2022` with the JSON-LD contexts the application provides
  as files (`contexts`), the verification methods and `CredentialVerifier`.
- `Securing`: the issuer's credentials secured as JSON Web Tokens or with `eddsa-rdfc-2022` proofs, as configured,
  with the issuer's verification method `<issuer id>#key-1`, each returned as a `SecuredCredential` that carries its
  content and its media type.
- `StatusLists`, the port of the application's status lists, and `StatusListContent`; `StatusListUrls`, the entry
  a revocable credential carries and the list an entry points to, its path read by `phil/url`, `localhost` refused unless
  `allow_localhost` is true, and the whole URL compared with the route's.
- The routes of the issuer's profile with its Multikey, of its JSON Web Key Set, and of each status list as a secured
  `BitstringStatusListCredential`, all cacheable and open to other origins.
- The verification page: a credential pasted or a baked PNG or SVG image, checked for its proof, its period, its status
  in the application's lists and, when given, its recipient's identity; a `422` when it does not hold; its layout
  configurable; in English and French; its checks counted against a limiter of `phil/rate-limit-bundle` named by
  `verification.rate_limit`, a limiter that bundle does not declare stopping the build.
- `RemoteVerificationMethods`, enabled by `remote_issuers`: the keys of issuers the application does not configure,
  read through `phil/safe-http` — public HTTPS hosts only, redirects checked, time and bytes bounded — from the
  profile at their HTTPS identifier or, for a `did:web`, from the DID document at the address `DidWeb` of
  `phil/open-badges` gives, the document holding
  only when its `id` is that identifier; the keys kept those of its `verificationMethod` it controls and asserts, at
  most 20: Ed25519 as `Multikey` or `JsonWebKey`, RSA as `JsonWebKey` read by `RsaKey::fromJwk()`, a key with a private member left aside, so that
  `EdDSA` and `RS256` tokens and `eddsa-rdfc-2022` documents of other issuers verify; the keys, or the refusal,
  cached for a bounded time in the application's pool; an optional list of trusted issuers, HTTPS or `did:web`; a
  clear refusal when the document cannot be read; the checks of the verification page still counted by its limiter.
- The documentation in `doc/`, one file per topic, indexed by the README, with where 1EdTech conformance testing
  stands and how to verify a credential today.
- The fuzz target `issuer-profile`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
