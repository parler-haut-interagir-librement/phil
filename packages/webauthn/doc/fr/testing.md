<!-- phil-dev source-sha256=dc9ed2ab9e42dbfbce8fb623d80aee628fcd99d2001e2c5c1b1bb67c09a6dee5 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans réseau ni navigateur : les authentificateurs de test de
`tests/Support` tiennent des clés ES256, RS256 et EdDSA, les écrivent en COSE et en SPKI, et signent comme le ferait un
authentificateur. Chaque vérification de `Verifier` a un test qui la casse seule. Dans le monodépôt, Infection tient le
paquet à 100 % des mutants couverts.

## Cibles de fuzzing

| Cible | Lit |
|---|---|
| `webauthn-cbor` | Du CBOR que personne n'a écrit : une valeur, ou `MalformedInput`, et une table qui est une clé COSE se lit comme telle ou est refusée. |
| `webauthn-cose` | Des clés publiques que personne n'a écrites, en COSE et en SPKI : une clé d'un des trois algorithmes, ou `MalformedInput` ; aucune clé ne vérifie une signature vide. |
| `webauthn-authenticator-data` | Des données d'authentificateur que personne n'a écrites : leurs parties, toutes prises de l'entrée, ou `MalformedInput`. |
| `webauthn-client-data` | Des données client que personne n'a écrites : `MalformedInput` ou `VerificationFailed`, jamais une autre exception. |

```sh
vendor/bin/phil-dev fuzz webauthn-cbor webauthn-cose webauthn-authenticator-data webauthn-client-data --budget=60
```

Leurs graines sont dans `tests/Fuzz/corpus/<cible>`.
