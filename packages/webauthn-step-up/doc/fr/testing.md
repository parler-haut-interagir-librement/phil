<!-- phil-dev source-sha256=2d132f11b3d74805e8d7ffa36b994b1feeac4c36dc0a71f6c567af1441eb8c22 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans réseau ni navigateur : un authentificateur de test, dans
`tests/Support`, tient une clé ES256, une RS256 et une EdDSA, les écrit en COSE et en SPKI, et signe des assertions
comme le feraient un navigateur et un authentificateur. Chaque vérification de `confirm()` a un test qui la casse
seule. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Cibles de fuzz

| Cible | Lit |
|---|---|
| `webauthn-step-up-assertion` | Des réponses de navigateur que personne n'a écrites : une réponse dont les données client et les données d'authentificateur se lisent, ou `MalformedInput`, jamais une autre exception ni un avertissement. |

```sh
vendor/bin/phil-dev fuzz webauthn-step-up-assertion --budget=60
```

Leurs graines sont dans `tests/Fuzz/corpus/<cible>`.
