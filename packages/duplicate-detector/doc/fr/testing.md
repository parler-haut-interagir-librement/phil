<!-- phil-dev source-sha256=98dc5bfbcf4f14a6ffa03422b2bcf836ecb282d7b41abb1f02762d123f8382c1 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `compare`, dans `tests/Fuzz`, lit deux valeurs quelconques et vérifie que chaque similarité reste
entre 0 et 1, donne la même chose dans les deux sens et 1 pour une valeur avec elle-même, que le score d'une comparaison
est la somme de ses poids et que son verdict suit les seuils, et qu'un plan de fusion garde les deux fiches et prend
chaque valeur de l'une d'elles.

Le banc `DuplicateDetectorBench` mesure un balayage de 5 000 personnes bloquées par code postal et par adresse
courriel, et les candidats d'une personne parmi 200.

## Tester du code qui détecte

Construisez le détecteur sur des règles aux poids ronds, pour que les scores d'un test se lisent facilement :

```php
$rule = static fn (string $field): Rule => new Rule($field, new Exact(), [new Level(1.0, 0.8, 0.1), new Level(0.0, 0.1, 0.8)]);
$detector = new DuplicateDetector([$rule('name'), $rule('email')], new Thresholds(6.0, 3.0));

// Each field weighs +3 bits when it agrees, -3 when it does not.
self::assertSame(Verdict::Duplicate, $detector->compare($left, $right)->verdict);
```

`InMemoryDismissedPairs` tient lieu du magasin de l'application.
