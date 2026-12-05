<!-- phil-dev source-sha256=fcfe54fbea4064bca419d193525fcc72b05fd54d6b28d9f48eecc6b3556f9c98 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données ni réseau, sur le magasin en mémoire. Dans
le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `merge`, dans `tests/Fuzz`, lit trois textes quelconques avec chaque découpage et vérifie qu'un
changement qui s'applique pointe sur le texte même qu'il retire, que chaque changement s'applique sur la base et donne
le texte proposé, et qu'une fusion reste en UTF-8.

Le banc `SuggestedEditsBench` mesure la relecture d'une suggestion de 50 changements sur environ 60 Kio, contre le
contenu inchangé et contre un contenu changé à 50 autres endroits, fusionnée, et la file parmi 2 000 suggestions.

## Tester du code qui suggère

Construisez le service sur `InMemorySuggestionStore`, une politique du test et la `MockClock` de Symfony :

```php
$edits = new SuggestedEdits(new InMemorySuggestionStore(), $policy, new MockClock('2026-12-04 10:00:00'));
$suggestion = $edits->submit('alice', Target::of('answer:1'), 'a b', 'a c', 'Why');

self::assertSame('a c', $edits->accept($suggestion->id, 'rita', 'a b')->text);
```
