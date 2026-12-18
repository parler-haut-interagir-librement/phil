<!-- phil-dev source-sha256=cff6382ccc64ea2550b2841c4120949510bca6dfcca031c345837475e75016d6 -->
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
| CredentialParseProbe | JSON, un jeton, un bloc PNG `iTXt` `openbadgecredential`, un élément SVG `credential` de `https://purl.imsglobal.org/ob/v3p0`, sa première section CDATA | Intégré là, le jeton dans `verify`, le document en une seule section CDATA | `ValidatorConformanceTest`, `BakingTest` |
| JsonLDValidationProbe | Le document s'étend en JSON-LD | Seulement des termes des contextes embarqués | Tests de `JsonLd` |
| ContextPropertyProbe | `@context` est le contexte VC 2.0, puis le contexte OB 3.0.3 | Exactement ces deux | `ValidatorConformanceTest` |
| TypePropertyProbe | `VerifiableCredential` et `OpenBadgeCredential` ou `AchievementCredential` | `VerifiableCredential`, `OpenBadgeCredential` | `ValidatorConformanceTest` |
| JsonSchemasProbe, InlineJsonSchemaProbe | Le schéma JSON d'`AchievementCredential`, et les schémas que nomme un titre | Le respecte, non sécurisé, avec sa preuve et en revendications d'un jeton ; n'en nomme aucun | `JsonSchemaConformanceTest` |
| CredentialSubjectProbe | `AchievementSubject`, un `id` ou un `identifier` de type `IdentityObject`, une réalisation dont les critères ont un `id` ou un `narrative` | Tout | `ValidatorConformanceTest` |
| IssuerProbe | Un `Profile` ; son `url` joignable (un simple avertissement) | Un `Profile` | `ValidatorConformanceTest` |
| EmbeddedProofProbe | Une `DataIntegrityProof` `eddsa-rdfc-2022` pour `assertionMethod` ; sa méthode résolue, son contrôleur l'émetteur | La preuve ; voir l'écart 2 pour la méthode | `ValidatorConformanceTest`, `EddsaRdfc2022Test` |
| ExternalProofProbe | Un jeton signé en `RS256` ou `ES256` ; sa clé dans `jwk`, ou lue à `kid` | `RS256` sans `kid` : voir [Sécurisation](securing.md#pour-le-validateur-de-1edtech) | `ValidatorConformanceTest` |
| RevocationListProbe | `1EdTechRevocationList` ou une Bitstring Status List | Une Bitstring Status List | Tests de `Status` |
| ExpirationProbe, IssuanceProbe | `validUntil` pas dépassé, `validFrom` atteint | Les deux écrits | `CredentialIssuerTest` |

## Schéma JSON

Les schémas JSON d'Open Badges 3.0 qu'applique le validateur — `AchievementCredential`, `EndorsementCredential` et
`Profile`, dans leur adaptation JSON-LD du brouillon 2019-09 — sont copiés tels quels dans `tests/Fixtures/ob30-schema`
(voir NOTICE) et lus sous leur `$id` : rien n'est téléchargé. `JsonSchemaConformanceTest` valide avec eux, par
`opis/json-schema` (une dépendance de développement seulement) : le titre pour chaque genre de destinataire, avec
toutes ses parties facultatives, avec sa preuve Data Integrity et en revendications d'un jeton ; un appui ; le
document de profil.

## Comparaison avec rdf-canonize

`tests/Interop/rdf-canonize` compare les formes canoniques de la bibliothèque à celles de
[rdf-canonize](https://github.com/digitalbazaar/rdf-canonize), le RDFC-1.0 de la pile JSON-LD de Digital Bazaar, sur
la suite du W3C, sur les jeux de données des titres qu'émet la bibliothèque et sur des jeux de données aléatoires,
riches en nœuds anonymes, tirés d'une graine. Il demande Node.js et npm, et se lance à la main, pas dans les portes :

```sh
cd packages/open-badges/tests/Interop/rdf-canonize
npm install --ignore-scripts
sh compare.sh                          # un nouveau dossier temporaire, 500 jeux aléatoires, graine 1
sh compare.sh /tmp/rdfc 5000 42        # un dossier, un nombre et une graine à soi
```

Il affiche chaque jeu de données dont les formes canoniques diffèrent, avec leur différence, et sort avec le code 1
s'il y en a un. Un jeu qu'un côté refuse pour sa limite de travail est listé, sans échec : les deux limites ne sont pas
les mêmes.

## Écarts

1. **Jetons signés en Ed25519.** Le validateur n'accepte que `RS256` et `ES256` : un jeton de l'algorithme par défaut
   de la bibliothèque, `Ed25519`, y échoue. Un jeton signé par `RsaSigner` sans identifiant de clé passe cette sonde :
   voir [Sécurisation](securing.md#pour-le-validateur-de-1edtech).
2. **La méthode `<id de l'émetteur>#key-1`.** Pour une méthode dont l'adresse est en `https`, le validateur lit le
   document comme une clé munie de son propre `controller`, ce qu'un profil n'est pas. Il résout une méthode hors ligne
   quand son fragment est la Multikey de la clé : `<id de l'émetteur>#z6Mk…`. Un émetteur qui nomme ainsi sa méthode, et
   la liste dans son profil, passe cette sonde comme notre vérificateur. Le validateur accepterait toute clé ainsi
   nommée ; notre vérificateur, seulement une que liste le profil.
3. **Le passage réel.** Le validateur lit le profil, les clés et les listes d'état de l'émetteur : il se fait sur les
   titres d'un émetteur public, avec un compte chez 1EdTech.

## Non offert

Open Badges 2.0, `eddsa-jcs-2022`, les suites cryptographiques ECDSA et `ES256`, la liste de révocation de 1EdTech, et
RDFC-1.0 en SHA-384.
