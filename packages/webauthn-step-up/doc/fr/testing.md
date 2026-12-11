<!-- phil-dev source-sha256=6d5ac32b2173521fc27b1ef370c74507b5f4f865c03c93669361c70e1f2b6c2b -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans réseau ni navigateur : l'authentificateur de
[phil/webauthn-fixtures](https://github.com/parler-haut-interagir-librement/webauthn-fixtures), exigé en développement,
tient une clé ES256, une RS256 et une EdDSA, les écrit en COSE et en SPKI, et signe des assertions comme le feraient un
navigateur et un authentificateur. Chaque vérification de `confirm()` a un test qui la casse seule. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

## Cibles de fuzz

| Cible | Lit |
|---|---|
| `webauthn-step-up-assertion` | Des réponses de navigateur que personne n'a écrites : une réponse dont les données client et les données d'authentificateur se lisent, ou `MalformedInput`, jamais une autre exception ni un avertissement. |

```sh
vendor/bin/phil-dev fuzz webauthn-step-up-assertion --budget=60
```

Leurs graines sont dans `tests/Fuzz/corpus/<cible>`.
