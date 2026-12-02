<!-- phil-dev source-sha256=de0467018a4b8e55c73920e85a62cfb048cbe6c325423abdffaa57042cc329bb -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : les identifiants, les
mesures et ce que chacune refuse, la comparaison des mots-clés — mots entiers, casse, espaces, guillemetage —, la
lecture stricte d'un filtre, les verdicts d'un spectateur compilé, les destinataires d'une notification et le nombre de
lectures qu'ils coûtent, l'expiration et la purge, et le magasin en mémoire. Dans le monodépôt, Infection maintient le
paquet à 100 % des mutants couverts.

La cible de fuzzing `filter-definition`, sous `tests/Fuzz`, donne n'importe quel JSON au lecteur de filtre et au
comparateur : un filtre est lu dans ses bornes ou refusé avec `InvalidUserBlock`, se relit identique, correspond à ses
propres mots-clés, et juge n'importe quel texte sans erreur du moteur d'expressions régulières. Le banc d'essai
`UserBlocksBench` mesure un spectateur chargé compilé — 1 100 mesures, 50 filtres de 30 mots-clés —, 2 Ko de texte jugés
contre ces filtres, une mention vérifiée, et une notification vérifiée pour 1 000 destinataires.

## Tester du code qui lit des mesures

Construisez `UserBlocks` sur un `InMemoryUserBlocksStore` avec le `MockClock` de Symfony, et avancez l'horloge pour
mettre fin à une mesure :

```php
$clock = new MockClock('2026-12-02 10:00:00');
$blocks = new UserBlocks(new InMemoryUserBlocksStore(), $clock);

$blocks->mute('ada', 'bob', new DateTimeImmutable('2026-12-02 11:00:00'));
self::assertFalse($blocks->notifies('ada', new Content('bob', 'hi')));

$clock->modify('+1 hour');
self::assertTrue($blocks->notifies('ada', new Content('bob', 'hi')));
```
