<!-- phil-dev source-sha256=d1e875514685e3711e5e848cee3dfc5caffb45ca60fb6bad4d65616f216ae738 -->
# Conformité

[English](../conformance.md)

Ce que la bibliothèque a passé, devant quelle suite ou quel outil, et ce qui la sépare encore d'une conformité
annoncée. Aucune conformité n'est annoncée avant le passage du validateur de 1EdTech sur les titres d'un émetteur
public.

## Canonicalisation de jeux de données RDF (RDFC-1.0)

La suite de tests du W3C pour RDFC-1.0, copiée telle quelle dans `tests/Fixtures/rdfc10` (dépôt `w3c/rdf-canon`,
commit `5ffaaa1` du 2026-11-14) avec son manifeste, tourne dans `tests/Unit/Rdf/W3cRdfcSuiteTest.php` : chaque test que
le manifeste liste, lu dans celui-ci.

| Tests | Résultat |
|---|---|
| 63 tests d'évaluation (N-Quads canoniques) | Passent |
| 20 tests de correspondance (table des identifiants émis, `Canonicalizer::labels()`) | Passent |
| Le test négatif, test074 (une clique de 10 nœuds anonymes) | Refusé, comme l'attend la suite, par les limites de travail |
| test075, évaluation et correspondance, qui hachent en SHA-384 | Sautés : `eddsa-rdfc-2022` hache en SHA-256, seul hachage offert |

Les graphes empoisonnés que la suite dit calculables dans des limites (test044 à test046) le sont, dans `MAX_CALLS` et
`MAX_PERMUTED`.

## Le validateur de 1EdTech

L'inspecteur OB 3.0 du validateur (`1EdTech/digital-credentials-public-validator`, commit `f70f568` du 2026-12-04)
passe ses sondes dans l'ordre et s'arrête à la première qui échoue. Ce que chacune vérifie, face à ce qu'émet la
bibliothèque :

| Sonde | Ce qu'elle vérifie | La bibliothèque | Test |
|---|---|---|---|
| CredentialParseProbe | JSON, un jeton, un bloc PNG `iTXt` `openbadgecredential`, un élément SVG `credential` de `https://purl.imsglobal.org/ob/v3p0` | Intégré là, le jeton dans `verify` | `ValidatorConformanceTest` |
| JsonLDValidationProbe | Le document s'étend en JSON-LD | Seulement des termes des contextes embarqués | Tests de `JsonLd` |
| ContextPropertyProbe | `@context` est le contexte VC 2.0, puis le contexte OB 3.0.3 | Exactement ces deux | `ValidatorConformanceTest` |
| TypePropertyProbe | `VerifiableCredential` et `OpenBadgeCredential` ou `AchievementCredential` | `VerifiableCredential`, `OpenBadgeCredential` | `ValidatorConformanceTest` |
| JsonSchemasProbe, InlineJsonSchemaProbe | Le schéma JSON d'`AchievementCredential`, et les schémas que nomme un titre | Pas vérifié hors ligne : aucun validateur de schéma JSON parmi les dépendances | Écart 3 |
| CredentialSubjectProbe | `AchievementSubject`, un `id` ou un `identifier` de type `IdentityObject`, une réalisation dont les critères ont un `id` ou un `narrative` | Tout | `ValidatorConformanceTest` |
| IssuerProbe | Un `Profile` ; son `url` joignable (un simple avertissement) | Un `Profile` | `ValidatorConformanceTest` |
| EmbeddedProofProbe | Une `DataIntegrityProof` `eddsa-rdfc-2022` pour `assertionMethod` ; sa méthode résolue, son contrôleur l'émetteur | La preuve ; voir l'écart 2 pour la méthode | `ValidatorConformanceTest`, `EddsaRdfc2022Test` |
| ExternalProofProbe | Un jeton signé en `RS256` ou `ES256` ; sa clé dans `jwk`, ou lue à `kid` | `RS256` ; voir l'écart 1 | `ValidatorConformanceTest` |
| RevocationListProbe | `1EdTechRevocationList` ou une Bitstring Status List | Une Bitstring Status List | Tests de `Status` |
| ExpirationProbe, IssuanceProbe | `validUntil` pas dépassé, `validFrom` atteint | Les deux écrits | `CredentialIssuerTest` |

## Écarts

1. **Jetons signés en Ed25519.** Le validateur n'accepte que `RS256` et `ES256` : un jeton de l'algorithme par défaut
   de la bibliothèque, `Ed25519`, y échoue. Un jeton signé par `RsaSigner` passe cette sonde, sans identifiant de clé :
   avec un `kid`, le validateur lit l'adresse comme une JSON Web Key, ce qu'un document de profil n'est pas.
2. **La méthode `<id de l'émetteur>#key-1`.** Pour une méthode dont l'adresse est en `https`, le validateur lit le
   document comme une clé munie de son propre `controller`, ce qu'un profil n'est pas. Il résout une méthode hors ligne
   quand son fragment est la Multikey de la clé : `<id de l'émetteur>#z6Mk…`. Un émetteur qui nomme ainsi sa méthode, et
   la liste dans son profil, passe cette sonde comme notre vérificateur. Le validateur accepterait toute clé ainsi
   nommée ; notre vérificateur, seulement une que liste le profil.
3. **Schéma JSON.** Les schémas de 1EdTech ne sont pas vérifiés hors ligne ; le validateur les vérifie au passage réel.
4. **SVG et `]]>`.** Un document qui contient `]]>` est intégré en plusieurs sections CDATA ; le validateur ne lit que
   la première.
5. **Le passage réel.** Le validateur lit le profil, les clés et les listes d'état de l'émetteur : il se fait sur les
   titres d'un émetteur public, avec un compte chez 1EdTech.

## Non offert

Open Badges 2.0, `eddsa-jcs-2022`, les suites cryptographiques ECDSA et `ES256`, la liste de révocation de 1EdTech, et
RDFC-1.0 en SHA-384.
