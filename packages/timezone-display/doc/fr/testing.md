<!-- phil-dev source-sha256=8df8b02272ecc710959be1b4495b56dee090f36d0e0c2c5e2de5642675317304 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Ses textes attendus
sont ceux des données ICU avec lesquelles PHP est compilé. Dans le monodépôt, Infection maintient le paquet à 100 %
des mutants couverts.

L'arithmétique des contrôleurs — décalages, écriture d'une heure dans un fuseau, locale que connaît le navigateur —
est dans `assets/src/zones.js`, testée par l'exécuteur de tests de Node :

```sh
node --test tests/js
```

La cible de fuzz `timezone-display-reported`, dans `tests/Fuzz`, lit n'importe quels octets comme le fuseau que
signale un navigateur et vérifie que chacun est refusé, ou lu et accepté sous le nom même qui a été envoyé, et écrit
par le formateur sans autre erreur.

## Tester du code qui montre des heures

Passez vous-même l'instant et les fuseaux à `LocalTimeFormatter` : il ne lit ni horloge ni environnement, si bien que
sa sortie ne dépend que d'eux et de la locale.
