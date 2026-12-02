<!-- phil-dev source-sha256=e5b5894d925a9871c6ab9e6f915431e35c5d8b060ed78eb90f9a1ad33420754a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : les règles et leur
lecteur, le registre sur le magasin en mémoire avec une horloge figée — plafonds, retraits, planchers, jours dans un
fuseau horaire, vote en série, corrections —, l'historique, l'oubli des comptes et la métrique des niveaux de
confiance. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

La cible de fuzzing `reputation-rules`, sous `tests/Fuzz`, donne n'importe quel JSON au lecteur de règles : il lit des
règles dans leurs bornes, ou les refuse avec `InvalidReputationRules`, jamais autre chose. Le banc d'essai
`ReputationBench` mesure une reconnaissance donnée, la situation et l'historique d'un registre de 2 000 entrées, et
des règles lues.

## Tester le code qui donne de la réputation

Construisez `Reputation` sur un `InMemoryReputationStore` avec le `MockClock` de Symfony, et avancez l'horloge pour
commencer une nouvelle journée :

```php
$clock = new MockClock('2026-12-01 10:00:00');
$reputation = new Reputation(ReputationRules::default(), new InMemoryReputationStore(), $clock);

$reputation->recognize('helpful', 'member-2', 'member-1', 'answer:1');
self::assertSame(11, $reputation->pointsOf('member-1'));
```
