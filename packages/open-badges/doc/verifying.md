# Verifying

## A credential

```php
use Phil\OpenBadges\DataIntegrity\DidKeyMethods;
use Phil\OpenBadges\Verification\CredentialVerifier;

$verifier = new CredentialVerifier(new DidKeyMethods(['https://example.org/issuer#key-1' => $publicKey]));
$verified = $verifier->verify($tokenOrJson, $clock->now());

$verified->credential;   // the credential, without its proof or registered claims
$verified->securedAs;    // 'jwt' or 'data-integrity'
$verified->issuer();     // the issuer's identifier
$verified->status();     // its StatusListEntry, or null
```

`verify()` takes a compact JSON Web Token or the JSON of a document with a Data Integrity proof:

1. A token: the key is the one its `kid` names, or the verifier's default method when it names none — never the JSON
   Web Key the token carries, which anyone can put there. The algorithm is the key's: a token whose `alg` is another
   one — `none`, `HS256` over a public key, `RS256` for an Ed25519 key — is refused before its signature is read, and
   `web-token/jwt-library` checks the signature with that one algorithm only. A token that marks a header parameter
   critical (`crit`) or leaves its claims unencoded (`b64`) is refused. Before the library parses it, the token is
   bounded: `JwtVerifier::MAX_LENGTH` bytes (1 MiB), three parts, a header and claims nested `JwtVerifier::MAX_DEPTH`
   levels (64) at most. Then `nbf` and `exp` are checked at the moment given: the token is valid from `nbf` included
   to `exp` excluded. Both are numbers of seconds, with or without a fraction, compared to the microsecond; a value of
   another type is refused. The registered claims must agree with the fields they mirror: `iss` is the issuer, and,
   when present, `jti` is the credential's `id`, `sub` the `id` of its `credentialSubject`, `nbf` and `exp` the same
   second as its `validFrom` and `validUntil`; a claim without its field is refused too.
2. A document: the proof is a `DataIntegrityProof` of `eddsa-rdfc-2022` for `assertionMethod`, its verification method
   is found, and its signature is checked over the canonical forms. The document is then read by its keys, so
   they must say what was signed: see [what the keys say](#what-the-keys-say). The period the signed dataset states of
   the credential must also be its `validFrom` and `validUntil` strings and nothing else: a moment written under an
   alias of a context the application adds, as a value object, or in another node of the same identifier, which the
   check of the period would not read, is refused.
3. Either way, the key must be one of the credential's issuer: the verification method is the issuer's identifier, a
   fragment of it (`https://example.org/issuer#key-1` for the issuer `https://example.org/issuer`), or a method the
   verifier lists for that issuer. A token's `iss` claim must be the issuer too.
4. Either way again, one rule of validity: the credential is valid from its `validFrom` included to its `validUntil`
   excluded, compared to the microsecond at the moment given.

The moments of `validFrom` and `validUntil` are read strictly, by the same reader as the issuers use: RFC 3339 as an
XML Schema `dateTimeStamp` writes it — `2026-11-07T10:00:00Z`, `2026-11-07T10:00:00.250-05:00` —, each part within its
range. A date PHP would carry over to another one (30 February, hour 24, a leap second, an offset beyond 23:59) is
refused, as is a lower-case `t` or `z`.

Without a moment, the period is checked at the time of the PSR-20 clock given to the verifier (`clock:`), or of
Symfony's `Clock::get()` without one: a test freezes either with `MockClock` or `ClockSensitiveTrait::mockTime()`. A
credential that does not verify raises `InvalidCredential`, with the reason. Whatever it holds, an input longer than
1 MiB is refused before anything trims or parses it.

`JwtVerifier` and `EddsaRdfc2022::verify()` are public for an application that knows how its credentials are secured.

## Verification methods

`DidKeyMethods` knows the keys the application gives it, by verification method identifier — its own issuer's, a
partner's — and every Ed25519 `did:key`, whose key is its identifier. It fetches nothing: a credential signed by a key
the application does not know is refused.

A known key signs only in its own issuer's name. A key is the issuer's when its verification method is under the
issuer's identifier, so a partner's key cannot issue in another issuer's name, and a self-made `did:key` signs only
for the issuer that is that `did:key`. A key published elsewhere, such as `https://keys.example.org/1` for the issuer
`https://example.org/issuer`, is listed for its issuer:

```php
$verifier = new CredentialVerifier($methods, controllers: [
    'https://example.org/issuer' => ['https://keys.example.org/1'],
]);
```

To verify issuers of other kinds, the application implements `VerificationMethods` (see
[Extension points](extension-points.md)), fetching and caching their profiles as it decides.

## Issuers identified by `did:web`

An issuer identified by a `did:web` publishes its keys in its DID document, on its own site. `DidWebMethods` reads it
when a credential names one of its methods, and passes every other method to the methods it is given — the
application's keys and every `did:key` by default:

```php
use Phil\OpenBadges\Adapter\SafeHttpFetcher;
use Phil\OpenBadges\DataIntegrity\DidKeyMethods;
use Phil\OpenBadges\Did\DidWebMethods;
use Phil\OpenBadges\Verification\CredentialVerifier;

$methods = new DidWebMethods(new SafeHttpFetcher(), new DidKeyMethods($knownKeys));
$verified = new CredentialVerifier($methods)->verify($tokenOrJson);
```

The document of `did:web:example.org` is at `https://example.org/.well-known/did.json`; the one of
`did:web:example.org:issuers:42` at `https://example.org/issuers/42/did.json`; a port is written `%3A`
(`did:web:example.org%3A8443`). A host that is an IP address, `localhost` or a single name is refused, and so is a
segment `.`, `..`, or one holding an escaped slash.

The key of `did:web:example.org#key-1` is accepted when the document:

| Rule | Why |
|---|---|
| Has the `id` `did:web:example.org` | A document served for another identifier says nothing of this one. |
| Lists the method in `verificationMethod`, or embeds it in `assertionMethod`, as `#key-1` or whole | The method is the issuer's. |
| Names it in `assertionMethod` | The issuer signs credentials with it, not only signs in. |
| Gives `controller` as `did:web:example.org` | Nobody else controls the key. |
| Holds the key as a `publicKeyMultibase`, an Ed25519 Multikey, or a `publicKeyJwk`: Ed25519 (`OKP`) or RSA of 2048 to 8192 bits | The algorithms of Open Badges 3.0; a document that publishes a private key is refused. |
| Is a JSON object of 256 KiB and 16 levels at most | A document is read within bounds. |

`SafeHttpFetcher` reads the document through `phil/safe-http`: over HTTPS only, a host on a private network refused,
each redirect checked and kept on HTTPS, within 5 seconds of silence and 10 in all, 256 KiB at most, and only when it
answers 200 whole. It identifies itself as `PhilOpenBadges/0.1`; a client of `phil/safe-http` with other limits is given
to its constructor.

Each verification reads the document again: `DidWebMethods` keeps nothing between two calls, so it is safe in a
long-running worker. An application that verifies often decorates its `DocumentFetcher` with a cache, the documents
kept a few minutes, and calls `reset()` of `SafeHttpFetcher` between the messages of a worker. A document that cannot
be read, or that does not give the key, raises `InvalidCredential` with the reason; the credential does not verify.

## The recipient

A verified credential proves who issued it, not who presents it. `Recipient::identifies()` checks that the subject is
the person in front of the verifier: their DID, or the e-mail address or URL whose salted hash the credential holds,
compared in constant time.

```php
use Phil\OpenBadges\Recipient;

Recipient::identifies($verified->credential['credentialSubject'], $emailTheyGive);
```

## The status

A credential with a status entry can be revoked. `verify()` does not read the status, so a revoked credential still
verifies: see [Revocation](revocation.md) to read its status list.

## What the keys say

A Data Integrity signature covers the RDF dataset of a document, not its JSON: the same dataset can be written with other
keys. An application reads the keys, so `verify()` refuses a document whose keys could say something else than what
the issuer signed:

| Refused | Why |
|---|---|
| A context written in the document, a node or the proof, instead of named by its URL | It could make `name` mean something else, and the real name stay signed under its full IRI. |
| A first context other than Verifiable Credentials 2.0 | Its protected terms are what the others are read after. |
| A node where two keys give the identifier: `@id` and `id` | Only one is signed. |
| A property or a type written under its full IRI, a compact IRI or a keyword, when the contexts have a term for it | `credentialStatus` would be signed, and not found. |

An application with a vocabulary of its own names its context by URL and gives the document to `BundledContexts`.

## The JSON-LD subset

The processor reads the JSON-LD 1.1 that verifiable credentials use: contexts by URL from the loader, embedded
contexts when signing, `@vocab`, `@propagate`, terms with `@id`, `@type`, `@container` (`@set`, `@list`, `@graph`), `@context` and
`@prefix`, type-scoped and property-scoped contexts, keyword aliases and compact IRIs, value objects with a type or a
language. It refuses rather than reads differently: `@import`, `@base`, a default `@language` or `@direction`,
reverse properties, nesting, index and language maps, JSON literals, lists of lists.

Protected terms are enforced as JSON-LD 1.1 does: a term a context protects — the terms of the Verifiable Credentials
2.0 and Open Badges 3.0 contexts are — may be defined again by a later context only exactly the same, and a context `null`
does not clear it; a context scoped to a property may redefine it. A credential whose contexts redefine `id`, `type`
or `name`, or whose second type would redefine `issuer` or `credentialSubject`, is refused rather than read with
another meaning than the issuer signed.

The contexts come from a `ContextLoader`; `BundledContexts` serves Verifiable Credentials 2.0, Open Badges 3.0.3 and
CLR 2.0.1, and those the application adds, and refuses every other URL.

Each document is bounded: nodes nest at most 32 deep, contexts load each other at most 8 deep, a document yields at
most 10,000 quads, and the canonicalization refuses a dataset that takes more than 2,000 n-degree hashes, or
permutes more than 5 indistinguishable blank nodes at once.
