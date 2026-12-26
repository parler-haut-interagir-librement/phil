<!-- phil-dev source-sha256=700d0e17b38c3336840ec552f27b3c237383f466a5655281e0e5a53287032c38 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans réseau ni navigateur : les authentificateurs de
[phil/webauthn-fixtures](https://github.com/parler-haut-interagir-librement/webauthn-fixtures), exigé en développement,
tiennent des clés ES256, RS256 et EdDSA, les écrivent en COSE et en SPKI, et signent comme le ferait un
authentificateur. Chaque vérification de `Verifier` a un test qui la casse seule. Les exemples du W3C, qu'aucun de ces
écrivains n'a faits, sont vérifiés aussi, ou refusés quand ils viennent d'un cadre ou emploient un algorithme que le
paquet ne lit pas. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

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
