# phil/open-badges

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/open-badges/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/open-badges)

**Open Badges 3.0 that anyone can verify: issued, signed, baked into the image, revoked, endorsed and gathered in a
learner record.**

phil/open-badges issues Open Badges 3.0 credentials — an `OpenBadgeCredential` in the data model of Verifiable
Credentials 2.0 — and verifies them. A credential says that an issuer recognizes an achievement of a recipient; it is
signed by the issuer's key, so that the recipient can take it anywhere — a portfolio, a professional profile, a
wallet — and anyone can check it with the issuer's public key, without asking the site that issued it.

It is for any PHP application that recognizes what people do: a training platform that awards certificates, a
community that thanks its volunteers, an event that credits its speakers. The library reads no account and stores
nothing: the application says who the recipient is, as they give it, and keeps what it issued.

It is a plain PHP library on PHP's extensions, `phil/url` and `phil/safe-http`. A credential is secured in one of the
two ways Open Badges 3.0 recognizes: as a JSON Web Token (`Ed25519` or `RS256`), or with an embedded Data Integrity proof
of the `eddsa-rdfc-2022` cryptosuite, for which the library carries its own JSON-LD processor and RDF canonicalization.
Verifying fetches nothing unless the application asks for it: the JSON-LD contexts are bundled, and the keys are the
ones the application gives, or those a `did:web` issuer publishes in its DID document, read within bounds.

## Status

| Part | State |
|---|---|
| Issuers, achievements, recipients (DID, hashed e-mail address or URL), `OpenBadgeCredential` | Implemented and tested |
| VC-JWT with `Ed25519` (`EdDSA` still verified) and `RS256` (RSA of 2048 bits or more), keys read from PEM, JSON Web Keys and Multikeys | Implemented and tested |
| Issuers identified by `did:web`: their DID document read through `phil/safe-http`, its keys checked | Implemented, tested and fuzzed |
| Data Integrity `eddsa-rdfc-2022`, JSON-LD in safe mode, RDFC-1.0 canonicalization | Implemented, tested against the W3C vectors, passes the W3C RDFC-1.0 suite |
| Baking into PNG (`iTXt`) and SVG, reading back | Implemented, tested and fuzzed |
| Revocation and suspension through a Bitstring Status List | Implemented and tested |
| Endorsements, Comprehensive Learner Record 2.0 | Implemented and tested |
| The 1EdTech conformance validator | Its offline checks held against the library, gaps listed in [Conformance](doc/conformance.md); the real run is part of the release |
| Open Badges 2.0, `eddsa-jcs-2022`, ECDSA cryptosuites, the 1EdTech revocation list | Not started |
| A Symfony bundle: the issuer's profile and keys served, the status lists, a verification page | Implemented in `phil/open-badges-bundle` |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements, installing, the keys. |
| [Issuing](doc/issuing.md) | Issuers, achievements, recipients, credentials. |
| [Securing](doc/securing.md) | JSON Web Tokens and Data Integrity proofs, the profile document. |
| [Verifying](doc/verifying.md) | `CredentialVerifier`, verification methods, `did:web` issuers, the recipient, the JSON-LD subset. |
| [Baking](doc/baking.md) | A credential in a PNG or an SVG image. |
| [Revocation](doc/revocation.md) | Status entries, status lists and their credential. |
| [Endorsements and learner records](doc/endorsements-and-clr.md) | `EndorsementCredential` and CLR 2.0. |
| [Extension points](doc/extension-points.md) | Signers, verification methods, DID document fetchers, context loaders. |
| [Exceptions](doc/exceptions.md) | `OpenBadgesException` and its three exceptions. |
| [Testing](doc/testing.md) | The library's tests, vectors, fuzz targets and benchmark. |
| [Conformance](doc/conformance.md) | The W3C RDFC-1.0 suite, the probes of the 1EdTech validator, the gaps. |
| [Reference](doc/reference.md) | Every type of the library, with its role. |
| [Upgrading](doc/upgrading.md) | What changes from one version to the next. |

## Quick start

```sh
composer require phil/open-badges
```

```php
use Phil\OpenBadges\Achievement;
use Phil\OpenBadges\CredentialIssuer;
use Phil\OpenBadges\DataIntegrity\EddsaRdfc2022;
use Phil\OpenBadges\Issuer;
use Phil\OpenBadges\Key\Ed25519Signer;
use Phil\OpenBadges\Recipient;

$signer = Ed25519Signer::fromSeed($seed);              // 32 secret bytes
$issuer = new CredentialIssuer(new Issuer('https://example.org/issuer', 'Example'), $signer, 'https://example.org/issuer#key-1');
$achievement = new Achievement('https://example.org/badges/mentor', 'Mentor', 'Guided five newcomers.', 'Guide five newcomers through their first month.');
$recipient = Recipient::email($emailTheyGave, bin2hex(random_bytes(8)));

$token = $issuer->issue($achievement, $recipient, 'urn:uuid:'.$uuid, $awardedAt);     // VC-JWT

$document = new EddsaRdfc2022()->sign(                                                // Data Integrity
    $issuer->credential($achievement, $recipient, 'urn:uuid:'.$uuid, $awardedAt),
    $signer,
    'https://example.org/issuer#key-1',
    $now,
);
```

## Requirements

PHP 8.5 or later with the `dom`, `json`, `libxml`, `mbstring`, `openssl`, `sodium` and `zlib` extensions; tokens and
proofs are signed and verified by `web-token/jwt-library`.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See
[LICENSE](LICENSE). The bundled JSON-LD contexts keep their own notices: see [NOTICE](NOTICE).
