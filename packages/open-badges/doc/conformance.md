# Conformance

[Français](fr/conformance.md)

What the library has passed, against which suite or tool, and what stands between it and a claim of conformance. No
conformance is claimed until the 1EdTech validator has been run on credentials of a public issuer.

## RDF Dataset Canonicalization (RDFC-1.0)

The W3C test suite of RDFC-1.0, copied unchanged in `tests/Fixtures/rdfc10` (repository `w3c/rdf-canon`, commit
`5ffaaa1` of 2026-11-14) with its manifest, runs in `tests/Unit/Rdf/W3cRdfcSuiteTest.php`: each test the manifest lists,
read from it.

| Tests | Result |
|---|---|
| 63 evaluation tests (canonical N-Quads) | Pass |
| 20 map tests (issued identifiers map, `Canonicalizer::labels()`) | Pass |
| The negative test, test074 (a clique of 10 blank nodes) | Refused, as the suite expects, by the work limits |
| test075, evaluation and map, which hash with SHA-384 | Skipped: `eddsa-rdfc-2022` hashes with SHA-256, the only hash offered |

The poison graphs the suite says can be computed within limits (test044 to test046) are, within `MAX_CALLS` and
`MAX_PERMUTED`.

## The 1EdTech validator

The OB 3.0 inspector of the validator (`1EdTech/digital-credentials-public-validator`, commit `f70f568` of 2026-12-04)
runs its probes in order and stops at the first that fails. What each checks, against what the library issues:

| Probe | What it checks | The library | Test |
|---|---|---|---|
| CredentialParseProbe | JSON, a token, a PNG `iTXt` chunk `openbadgecredential`, an SVG `credential` element of `https://purl.imsglobal.org/ob/v3p0` | Baked there, the token in `verify` | `ValidatorConformanceTest` |
| JsonLDValidationProbe | The document expands as JSON-LD | Only terms of the bundled contexts | `JsonLd` tests |
| ContextPropertyProbe | `@context` is the VC 2.0 context, then the OB 3.0.3 context | Exactly those two | `ValidatorConformanceTest` |
| TypePropertyProbe | `VerifiableCredential` and `OpenBadgeCredential` or `AchievementCredential` | `VerifiableCredential`, `OpenBadgeCredential` | `ValidatorConformanceTest` |
| JsonSchemasProbe, InlineJsonSchemaProbe | The JSON Schema of `AchievementCredential`, and the schemas a credential names | Not run offline: no JSON Schema validator among the requirements | Gap 3 |
| CredentialSubjectProbe | `AchievementSubject`, an `id` or an `identifier` of type `IdentityObject`, an achievement whose criteria have an `id` or a `narrative` | All | `ValidatorConformanceTest` |
| IssuerProbe | A `Profile`; its `url` reachable (a warning only) | A `Profile` | `ValidatorConformanceTest` |
| EmbeddedProofProbe | A `DataIntegrityProof` of `eddsa-rdfc-2022` for `assertionMethod`; its method resolved, its controller the issuer | The proof; see gap 2 for the method | `ValidatorConformanceTest`, `EddsaRdfc2022Test` |
| ExternalProofProbe | A token signed with `RS256` or `ES256`; its key in `jwk`, or fetched at `kid` | `RS256`; see gap 1 | `ValidatorConformanceTest` |
| RevocationListProbe | `1EdTechRevocationList` or a Bitstring Status List | A Bitstring Status List | `Status` tests |
| ExpirationProbe, IssuanceProbe | `validUntil` not past, `validFrom` reached | Both written | `CredentialIssuerTest` |

## Gaps

1. **Tokens signed with Ed25519.** The validator accepts `RS256` and `ES256` only, so a token of the library's default,
   `Ed25519`, fails it. A token signed by `RsaSigner` passes this probe, given no key identifier: with a `kid` the
   validator fetches the address and reads it as a JSON Web Key, which a profile document is not.
2. **The method `<issuer id>#key-1`.** For a method whose address is `https`, the validator reads the document as a
   key with a `controller` of its own, which a profile is not. It resolves a method offline when its fragment is the
   key's Multikey: `<issuer id>#z6Mk…`. An issuer that names its method so, and lists it in its profile, passes this
   probe and our verifier alike. The validator would accept any key named so; our verifier, only one the profile lists.
3. **JSON Schema.** The schemas of 1EdTech are not checked offline; the validator checks them on the real run.
4. **SVG and `]]>`.** A document containing `]]>` is baked as several CDATA sections; the validator reads the first
   one only.
5. **The real run.** The validator fetches the issuer's profile, keys and status lists: it is run on credentials of a
   public issuer, with an account at 1EdTech.

## Not offered

Open Badges 2.0, `eddsa-jcs-2022`, ECDSA cryptosuites and `ES256`, the 1EdTech revocation list, and RDFC-1.0 with
SHA-384.
