# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/saml-sp` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- `PendingRequest::$kind`, a `RequestKind`: whether a request asked for a sign-in, the default, or a logout. An
  application that keeps its logout requests with `PendingRequests` gives them `RequestKind::Logout`, and checks the
  kind of the one it takes, so that a request of one never serves the other.

### Changed

- `ServiceProviderMetadata` publishes the logout service only when the service provider has a signing key pair: without
  one it cannot answer a logout request. Its address is still accepted as the destination of one.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Fixed

- `MetadataLoader::fromUrl(..., refresh: true)` keeps the cached metadata until the new one is fetched and read: an
  address that did not answer emptied the cache, and every sign-in then waited on it and failed.

### Security

- The message of `IdentityProviderRefused` names only the status codes SAML 2.0 defines, and says `an unknown status`
  for any other: the status is read before the signature, so that a stranger could write any text, a line break
  included, in the logs of the application. `$status` and `$subStatus` still hold the text received, unverified.
- The `cacheDuration` of the metadata bounds how long `MetadataLoader` keeps it, a minute at least: it was ignored, so
  that a certificate the identity provider withdrew stayed trusted until the lifetime of the cache, a day by default.
  `IdentityProviderMetadata::$cacheDuration` gives it in seconds; one that is not a duration is refused. The key of the
  cache names the entity too: the metadata is fetched once more after the update.
- A signed document with a relative namespace is refused with `InvalidSignature`, without a warning of PHP: a forged
  response wrote one for each of its levels, and ended with an error 500 where warnings are exceptions.

## 0.2.0-alpha - 2026-12-22

### Added

- `ReplayedLogoutRequest`: a logout request already accepted once, presented again.
- `HttpRedirect::MAX_QUERY`: the longest query of a redirected message, 65,536 bytes.

### Changed

- `LogoutProcessor` takes a `ReplayGuard` after the clock, before the policy: the one of `ResponseProcessor`, whose
  table or pool needs no change.
- `TimeWindow::checkIssued()` returns until when a message without an expiry of its own is remembered.

### Security

- A logout request is accepted once: one captured could be presented again, and sign the person out again, for as long
  as its issue instant held, twelve minutes by default.
- `HttpRedirect::receive()` refuses a query longer than 65,536 bytes before it cuts it into parameters.

## 0.1.5-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.4-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- The `validUntil` of identity provider metadata is the earliest of the `EntitiesDescriptor` that carries the entity,
  of the entity and of its `IDPSSODescriptor`: the expiry of a federation aggregate was ignored, so that the loader
  kept trusting the certificates and services of an expired aggregate.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.2-alpha - 2026-12-08

### Changed

- Requires `phil/safe-http` 0.3.0-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- The messages of `SafeHttpMetadataFetcher`, and of the metadata reader for a service address it refuses, show the
  address by its origin alone, `/…` standing for its path, query and fragment. Requires `phil/url` 0.1.6-alpha;
  earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.

## 0.1.0-alpha - 2026-11-24

### Added

- `SafeXml` and `XmlBudget`: documents from the outside read as UTF-8, without DOCTYPE, entity or processing
  instruction, never reaching the network, within a budget of bytes, depth and nodes (256 KiB, 32 levels, 10,000 nodes
  for a message; 4 MiB, 48 levels, 200,000 nodes for metadata).
- `Certificate`, `PrivateKey` and `KeyPair`: X.509 certificates from PEM or base64 DER, with their expiry and
  fingerprint; RSA private keys hidden from dumps; pairs checked to match.
- `SignatureVerifier`: enveloped XML signatures on one element — one signature, one reference to the element's own
  unique ID, exclusive C14N with its prefix list, the enveloped and exclusive C14N transforms only, RSA with SHA-256 and
  above, SHA-1 only when `SignaturePolicy` allows it, RSA keys of 2048 bits or more, the trusted certificates only,
  never `KeyInfo`; `Signer`: the same signatures written after the `Issuer`.
- `Decrypter`: encrypted assertions with RSA-OAEP (`rsa-oaep-mgf1p`, `xmlenc11#rsa-oaep`) and AES-GCM or AES-CBC,
  the encrypted key inside the data or beside it, every failure reading the same.
- `MessageFactory`: `AuthnRequest` (forced or passive authentication, name identifier format), `LogoutRequest` and
  `LogoutResponse`, with IDs of 160 random bits; `MessageSender`, `HttpRedirect` and `HttpPost`: the HTTP-Redirect
  binding with its signed query, verified on the query as received and inflated within the budget, and the HTTP-POST
  binding signed inside.
- `ResponseProcessor`: the Web Browser SSO profile on HTTP-POST — exactly one assertion, a direct child of the
  response, unique IDs, signatures verified on the elements read, the assertion signed unless configured otherwise,
  status, issuer, destination, recipient, audience, `InResponseTo`, times within a clock skew, encrypted assertions,
  unsolicited responses only when allowed, replay refused — returning a `SamlIdentity`; `SecurityPolicy` with the clock
  skew, the age of a response, the signature policy and the budget.
- `LogoutProcessor`: logout requests and responses of the identity provider, signed in the query or inside, checked
  for issuer, destination, times and the request answered.
- `MetadataReader`: the metadata of an identity provider from an `EntityDescriptor` or an `EntitiesDescriptor`, its
  signature verified when certificates are trusted, HTTPS services read by phil/url, signing certificates for a
  rollover; `MetadataLoader`: from XML or from its address, cached, expired metadata refused;
  `SafeHttpMetadataFetcher` through phil/safe-http; `ServiceProviderMetadata`: the metadata of the service provider.
- `AttributeMap`: the attributes of each `UserField`, with presets for Microsoft Entra ID, Okta and the LDAP and
  eduPerson names; `SamlIdentity`: name identifier, session, attributes and mapped fields, `subject()`.
- `ReplayGuard` and `PendingRequests`: the ports of the accepted assertions and of the requests waiting for their
  response, on a PSR-6 pool (`CacheReplayGuard`, `CachePendingRequests`) or in memory.
- `DbalReplayGuard`: the accepted assertions in a table of a Doctrine DBAL connection (`phil_saml_used_assertion` by
  default), keyed by the SHA-256 of the issuer and the ID, compared byte by byte, the expiry in UTC; the first use is
  one atomic insert on the primary key, refused by the database for a second server, with no read before it;
  `purge()` deletes the expired rows, `configureSchema()` adds the table to the schema of a migration; `doctrine/dbal`
  suggested.
- Response fixtures shaped as Microsoft Entra ID and Okta send them, signed and encrypted with test keys, and the
  signature wrapping, modification, comment, foreign key, unsigned and SHA-1 attacks; the fuzz target `saml-xml`; the
  benchmark `ResponseBench`.
- The documentation in `doc/`, one file per topic, indexed by the README; `CONTRIBUTING.md`, `SECURITY.md` and
  `CODE_OF_CONDUCT.md`.
