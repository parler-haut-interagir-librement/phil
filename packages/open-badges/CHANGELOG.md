# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/open-badges` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.0-alpha.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- Refuses `spomky-labs/pki-framework` before 1.6.5, which `web-token/jwt-library` installs: the earlier versions have
  advisories, the last one `GHSA-p4fv-3wh4-fgcj` of 2026-12-23, by which a chain of certificates costs seconds of CPU.
- A document secured with `eddsa-rdfc-2022` verifies only when its keys say what its signature covers. The signature is
  over the RDF dataset, while the document is read by its short keys, so that the holder of a genuine credential could
  show another name, another recipient or no status, and keep the signature:
  - its contexts are URLs, Verifiable Credentials 2.0 first: a context written in the document, one of its nodes or its
    proof is refused, since it could give `name` or `identityHash` another meaning;
  - a node where two keys give the identifier, `@id` beside `id`, is refused, when signing too, as is a `@list` with
    keys beside it;
  - a property or a type the contexts have a term for is written with that term: a revoked credential whose
    `credentialStatus` was written under its full IRI verified with no status to read.

  A credential the library issued verifies as before; the [upgrade notes](doc/upgrading.md) say what another issuer's
  document must follow.

## 0.6.0-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- An SVG holds a baked document as a single CDATA section, its `<` and `>` escaped as `\u003C` and `\u003E`, as
  `JSON_HEX_TAG` does: a document holding `]]>` was split into sections, of which the 1EdTech validator reads the first
  only, and one holding `</script>` kept it as written. The JSON means the same, and an image baked before still reads.

### Added

- The JSON Schemas of Open Badges 3.0 for `AchievementCredential`, `EndorsementCredential` and `Profile` are checked
  offline in the tests against what the library issues, with `opis/json-schema` as a development requirement only.
- `tests/Interop/rdf-canonize` compares the canonical forms with those of rdf-canonize, run by hand with Node.js;
  `doc/securing.md` describes the token the 1EdTech validator reads: `RS256`, with no `kid`.

## 0.5.2-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- A document secured with `eddsa-rdfc-2022` verifies only when the period its signed dataset states of the credential
  is its `validFrom` and `validUntil` strings: an expiry signed under the full IRI of the property, under an alias of
  a local context or as a value object was left out of the check of the period, so that an expired credential
  verified.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.5.1-alpha - 2026-12-11

### Added

- The W3C RDFC-1.0 test suite runs with the tests, read from its manifest: every evaluation and map test passes, the
  negative test is refused, the two SHA-384 tests are skipped. `doc/conformance.md` holds what the 1EdTech validator
  checks against what the library issues, and the gaps.

### Fixed

- The canonicalization counts a quad once for a blank node that fills two of its places, its subject and object for
  instance, as RDFC-1.0 does: such a dataset could get other labels than other implementations give it, and so an
  `eddsa-rdfc-2022` proof another implementation would not verify.

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.5.0-alpha - 2026-12-08

Ed25519 credentials are signed with the `alg` `Ed25519`.

### Changed

- Ed25519 keys sign with the `alg` `Ed25519` of RFC 9864, no longer `EdDSA`, which it deprecates:
  `Ed25519Signer::algorithm()` and `Ed25519Key::algorithm()` return `Ed25519`, `Ed25519Signer::signatureAlgorithm()` is
  the library's `Ed25519`, and the header of the tokens says `Ed25519`. The signature bytes, and so the
  `eddsa-rdfc-2022` proofs, are unchanged. `JwtVerifier` and `EddsaRdfc2022` still verify a credential signed with
  `EdDSA`, and a `VerificationKey` of its own whose `algorithm()` is `EdDSA`, as Ed25519.
- `RsaKey` and `RsaSigner` read their PEM through an instance of `JWKFactory`, no longer its static methods,
  deprecated in `web-token/jwt-library` 4.3.0.
- Requires `phil/safe-http` 0.3.0-alpha, released beside this version; earlier versions are no longer accepted.
- `CredentialVerifier` takes a PSR-20 clock, `clock:`, last and optional: `verify()` given no moment reads it, or
  Symfony's `Clock::get()` without one, no longer the system's time. `psr/clock` and `symfony/clock` are required.

### Security

- Requires `web-token/jwt-library` 4.3.1 or later, which fixes three advisories: ECDH-SS no longer reads an RSA private
  key of a key set as an elliptic curve scalar, PS256, PS384, PS512, RSA-OAEP and RSA1_5 no longer cost seconds without
  GMP, and the shared headers of a JSON JWE are no longer processed again for each recipient; earlier versions, 4.2
  included, are no longer accepted. `JwtSigner` no longer calls `JWSBuilder::create()`, deprecated in 4.3.0.
- `Issuer` refuses a contact address that is none without copying it into the message, which may reach a log:
  `The issuer's contact address is not an e-mail address.`
- `SafeHttpFetcher` names a DID document it could not read by the origin of its address alone, `/…` standing for its
  path, query and fragment. Requires `phil/url` 0.1.6-alpha; earlier versions are no longer accepted.

## 0.4.1-alpha - 2026-12-01

### Changed

- Requires the latest minor of each dependency (`phil/safe-http` 0.2, `symfony/service-contracts` 3.8), and of each
  development requirement (`symfony/http-client-contracts` 3.8).

### Security

- Requires `web-token/jwt-library` 4.2.6 or later, which fixes the advisories published on 2026-10-30 and 2026-11-08:
  the length of an AES-GCM tag, the key sizes of `dir`, AES key wrap and RSA, the timing of RSA-OAEP and RSA1_5, the
  cost of a crafted token, and decryption keys in stack traces; earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.4.0-alpha - 2026-11-18

The verifier refuses tokens whose registered claims contradict their credential and
contexts that redefine protected terms, `JwtSigner` refuses a credential carrying its own registered claims, and
`PngBaker` refuses bytes after `IEND`.

### Added

- `JwtSigner::CLAIMS`, the registered claims that mirror a credential's fields.

### Changed

- One strict reader of the moments of `validFrom` and `validUntil`, shared by `JwtSigner` and `CredentialVerifier`:
  RFC 3339 as an XML Schema `dateTimeStamp` writes it, each part within its range. A date PHP carried over to another
  one — 30 February, hour 24, a leap second, an offset beyond 23:59 — or a lower-case `t` or `z` is refused.
- `JwtSigner` writes `iss`, `jti` and `sub` only from string identifiers, refuses a period that is not made of moments,
  and refuses a credential that carries `iss`, `jti`, `sub`, `nbf` or `exp` of its own.
- `CredentialVerifier` applies one rule of validity to both forms: a token is valid from its credential's `validFrom`
  to its `validUntil`, as a document is, compared to the microsecond.
- The tests make their RSA keys while they run; the keys that must stay the same are marked as public test keys.

### Security

- `CredentialVerifier` refuses a token whose `jti`, `sub`, `nbf` or `exp` contradicts the credential's `id`, subject,
  `validFrom` or `validUntil`, or whose `iss` is not a string: a token could expose a period other than the one checked.
- The JSON-LD processor enforces `@protected`: a protected term is defined again only the same, except by a context
  scoped to a property, and a `null` context does not clear protected terms. A credential could give `id`, `type`,
  `name`, or through a second type `issuer` and `credentialSubject`, another meaning than its issuer signed.
- `CredentialVerifier` refuses an input over 1 MiB before it trims or decodes it.
- `PngBaker` checks the structure of the image on reading and on baking: a single `IHDR` of 13 bytes first, at most one
  `PLTE` before the image data, `IDAT` chunks that follow each other, an empty `IEND` after them and nothing after it.

## 0.3.0-alpha - 2026-11-17

`JwtVerifier` refuses a token whose `nbf` or `exp` is not a number, which it accepted.

### Security

- `JwtVerifier` reads `nbf` and `exp` as NumericDates, with or without a fraction of a second, and refuses a value of
  another type: a fractional value was skipped, so a signed credential passed before its start or after its expiry.

## 0.2.0-alpha - 2026-11-15

The two key contracts change. [Upgrading](doc/upgrading.md) lists what to change.

### Added

- `Signer::signatureAlgorithm()` and `Signer::jwk()`: the algorithm of `web-token/jwt-library` and the key it signs
  with; `VerificationKey::jwk()`, the public key it verifies with.
- `RsaKey::toJwk()`, the public JSON Web Key of an RSA key; `RsaSigner::MAX_BITS`; `Ed25519Key::BYTES`,
  `Ed25519Signer::SEED_BYTES` and `EddsaRdfc2022::SIGNATURE_BYTES`.
- `JwtVerifier::MAX_DEPTH`, the deepest nesting of a token's header and claims.

### Changed

- `web-token/jwt-library` signs, serializes and verifies the JSON Web Tokens, and makes and checks the Ed25519
  signatures of `eddsa-rdfc-2022` proofs.
- `JwtVerifier` refuses a token that marks a header parameter critical (`crit`) or leaves its claims unencoded
  (`b64`), and verifies the signature with the key's algorithm only, `EdDSA` or `RS256`; a key naming another
  algorithm verifies nothing.
- `RsaKey::fromPem()` refuses a modulus under 2048 or over 8192 bits; `RsaSigner::fromPem()` refuses one over 8192
  bits and a key that is not an RSA private key.

### Removed

- `Signer::sign()` and `VerificationKey::verify()`, replaced by the keys and algorithms handed to
  `web-token/jwt-library`.
- `RsaKey::details()` and `RsaKey::text()`.

## 0.1.1-alpha - 2026-11-14

### Added

- `RsaKey::fromJwk()`: an `RS256` issuer key read from a JSON Web Key of type `RSA`, its modulus of 2048 to 8192 bits
  and its exponent odd and at least 3; `RsaKey::MIN_BITS` and `RsaKey::MAX_BITS`.
- `DidWeb`: a `did:web` identifier and the HTTPS address of its DID document, a port written `%3A`, the host a name,
  never an IP address nor `localhost`, and no segment `.`, `..` or holding a slash.
- `DidWebMethods`: the verification methods of `did:web` issuers read from their DID documents — the document's `id`
  the identifier, the method listed or embedded, named in `assertionMethod` and controlled by the identifier, its
  key an Ed25519 Multikey or a public Ed25519 or RSA JSON Web Key, the document 256 KiB and 16 levels at most —, every
  other method passed to the methods given, `DidKeyMethods` by default; nothing kept between two calls.
- `DocumentFetcher`, the port that reads a DID document at its address, and `SafeHttpFetcher`, its adapter on
  `phil/safe-http`: HTTPS only, private networks refused, redirects checked and kept on HTTPS, the time and the bytes
  bounded, a document read only when it answers 200 whole; `reset()` between the messages of a worker.
- The fuzz target of the resolution of a `did:web` from its document.

### Changed

- `phil/safe-http` 0.2 accepted as well as 0.1.

## 0.1.0-alpha - 2026-11-11

### Added

- `Issuer`, `Achievement` and `Recipient`: the issuer's `Profile` with its web site, contact address, image and
  endorsements, and its profile document with its Ed25519 keys as Multikey verification methods; the achievement
  with its criteria, image and endorsements; the recipient as a DID or a salted SHA-256 hash of an e-mail address or
  URL, and `Recipient::identifies()` to check who presents a credential.
- `CredentialIssuer`: an `OpenBadgeCredential` of Verifiable Credentials 2.0 with its period of validity in UTC, its
  status entry and its endorsements, unsecured or secured as a JSON Web Token.
- `EndorsementIssuer`: the `EndorsementCredential` a third party signs for an achievement, a profile or a
  credential; `Endorsements`, the endorsements carried as documents or tokens.
- `Ed25519Signer`, `Ed25519Key`, `RsaSigner` and `RsaKey`: `EdDSA` through libsodium and `RS256` through OpenSSL,
  RSA keys of at least 2048 bits, Ed25519 keys read from and written as JSON Web Keys and Multikeys.
- `JwtSigner` and `JwtVerifier`: VC-JWT with the type `vc+jwt`, the key's identifier and JSON Web Key in the header,
  the registered claims mirroring the credential, the algorithm taken from the key and never from the token.
- `EddsaRdfc2022`: the Data Integrity cryptosuite `eddsa-rdfc-2022`, the proof signed over the SHA-256 of the
  canonical forms of its options and of the document; the W3C test vector reproduced.
- A JSON-LD 1.1 processor for the subset verifiable credentials use, in safe mode — a property no context defines is
  refused —, reading contexts only from `BundledContexts` (Verifiable Credentials 2.0, Open Badges 3.0.3, CLR 2.0.1)
  or what the application adds, nesting and quads bounded.
- The RDF Dataset Canonicalization RDFC-1.0, its work bounded against poison datasets; every evaluation test of the
  W3C suite passes.
- `DidKeyMethods`: the verification methods the application knows and every Ed25519 `did:key`, nothing fetched.
- `StatusList`, `StatusListEntry` and `StatusListIssuer`: revocation and suspension through a Bitstring Status List of
  at least 131,072 bits, GZIP-compressed and inflated within bounds, and its `BitstringStatusListCredential`.
- `ClrIssuer`: a Comprehensive Learner Record 2.0 embedding credentials with their proofs, and tokens as
  `EnvelopedVerifiableCredential`s.
- `PngBaker` and `SvgBaker`: a credential baked into and read from the `openbadgecredential` `iTXt` chunk of a PNG,
  every chunk and CRC checked, and the `openbadges:credential` element of an SVG, parsed without the network nor
  entities; the documentation advises sanitizing an uploaded SVG before baking it.
- `CredentialVerifier` and `VerifiedCredential`: a token or a document verified through the application's
  verification methods, the key accepted only for its own issuer — the issuer's identifier, a fragment of it, or a
  method listed for that issuer — and a token's `iss` matching the issuer, then its period of validity at a moment,
  the current time by default, and its status entry.
- `OpenBadgesException`, implemented by `InvalidBadge`, `InvalidCredential` and `InvalidImage`.
- The fuzz targets of the PNG reader, the SVG reader and the verifier, and the benchmark of verifying, signing and
  reading a baked image.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
