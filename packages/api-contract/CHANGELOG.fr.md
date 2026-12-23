<!-- phil-dev source-sha256=d16507d59167b82cf46505c4d0efa735597b400257a6adf735d0f4aaa1580c2d -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/api-contract` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.2.0-alpha - 2026-12-22

### Ajouté

- `OpenApiDocument::webhooks()` liste les opérations des `webhooks` d'un document OpenAPI 3.1 ou 3.2, en suivant un
  élément de chemin donné par une référence locale; `Operation::$webhook` et `Operation::label()` les distinguent dans
  les constats. `operation-id-unique`, `operation-id`, `json-content` et `operation-description` les lisent.
- La règle stricte `example-collections` : chaque liste des exemples est montrée avec un élément par l'un d'eux.
- `OpenApi\JsonComparison` : où deux valeurs JSON diffèrent, lues avec leur schéma; une liste marquée
  `x-unordered: true` est comparée sans ordre, comme un multiensemble. `OpenApiDocument::propertySchema()` et
  `itemSchema()` suivent un schéma.
- `ProblemDetails::DETAILS_MEMBER`.

### Modifié

- Le membre d'extension `details` d'un problème est toujours un objet JSON : `create()` refuse une liste ou un
  scalaire, `toArray()` écrit un objet vide `{}`, et `fromArray()` ignore un `details` du mauvais type.

### Corrigé

- `paths` accepte un document OpenAPI 3.1 ou 3.2 qui ne déclare que des `webhooks`, valide depuis OpenAPI 3.1, et
  relève un webhook qui ne contient pas d'objet d'élément de chemin.

## 0.1.0-alpha - 2026-11-12

### Ajouté

- Les détails de problème : `Problem\ProblemDetails`.
- Les signaux d'obsolescence : `Deprecation\DeprecationSignal`, `Deprecation\LinkHeader`, `Http\HttpDate` ; le port
  `Deprecation\ObservedDeprecations`.
- La lecture tolérante : `TolerantReading\TolerantEnum`.
- La vérification OpenAPI : `OpenApi\ContractVerifier`, `OpenApiDocument`, `Operation`, `RuleLevel` (minimal,
  recommended, strict), `Severity`, `Finding` et `Report` ; l'interface `Contract\OpenApiRule` ; dix-sept règles dans
  `OpenApi\Rule`, pour un document OpenAPI 3.0, 3.1 ou 3.2 d'une API REST qui parle JSON sans numéros de version. La
  lecture est bornée à 8 Mio, 128 niveaux et 500 000 valeurs ; les constats citent le document gardé imprimable et
  borné.
- Les exceptions : `ApiContractException`, `InvalidContractValue`, `UnknownAuthorityValue`, `UnreadableDocument`.
- La cible de fuzzing `openapi-verifier`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
