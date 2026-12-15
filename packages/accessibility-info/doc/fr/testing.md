<!-- phil-dev source-sha256=1b72b630240b275d73d1b287200db0d9092bbe2c058d47bd2f6dccfb542cfe36 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, base de données ni réseau. Elle vérifie les règles de chaque
texte et de chaque mesure, les limites des listes, chaque manque à lui seul, les changements qui remplacent et
retirent par identifiant, les interruptions en cours de part et d'autre de leurs moments, les réponses aux besoins
d'un visiteur, les valeurs schema.org, et chaque refus de la forme rangée avec sa place. Dans le monodépôt, Infection
tient le paquet à 100 % des mutants couverts.

La cible de fuzz `accessibility-info-json`, dans `tests/Fuzz`, lit n'importe quels octets comme des renseignements
rangés et vérifie qu'ils sont refusés avec `InvalidAccessibilityInfo`, ou lus en renseignements dont l'écriture se
relit à l'identique, avec les mêmes manques, et dont les valeurs schema.org nomment chaque offre une fois.

## Tester du code qui se sert des renseignements

Construisez les renseignements avec `AccessibilityInfo::of()`, ou lisez-les avec `AccessibilityInfoJson::decode()`, et
passez chaque moment explicitement : aucune méthode ne lit l'horloge.
