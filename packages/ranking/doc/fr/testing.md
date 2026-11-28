<!-- phil-dev source-sha256=5578fc705d3533f2913917e6d3edc5e4a520d10ec4a0b0296646a83827ea810e -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : chaque tri est vérifié
sur des chiffres calculés à la main — un score de 8 pèse exactement 1, une demi-vie le réduit de moitié —, avec la
fenêtre de remontée, l'horizon, les périodes, les départages et les bornes. Dans le monodépôt, Infection maintient le
paquet à 100 % des mutants couverts.

## Le banc d'essai

`tests/Benchmark/RankerBench.php` mesure les chemins chauds d'une communauté très active : trier cent mille entrées — le
maximum qu'un appel accepte par défaut — par Populaire et par Meilleur, et calculer dix mille clés Actif une à une,
comme le fait un rafraîchissement par lots. Dans le monodépôt, `composer bench` l'exécute.
