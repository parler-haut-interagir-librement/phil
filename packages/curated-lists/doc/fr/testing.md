<!-- phil-dev source-sha256=96d3abcb72ad30b67e35eaf2238dbdd53aa7a5ac17126b74f3c8938307708c37 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : les identifiants et les
éléments, la lecture stricte d'une liste et ses bornes, qui voit, remplit et modifie une liste selon chaque accès, les
collaborateurs, les entrées ajoutées, annotées, déplacées et retirées, la règle de contribution et quand elle est
consultée, les limites, les listes qui contiennent un élément, les exports Markdown et OPML et leur échappement,
l'export des données d'un membre, l'oubli d'un membre ou d'un élément, les événements, et le contrat des magasins, en
mémoire et sur SQLite, avec les lignes que verrouille le magasin DBAL. Dans le monodépôt, Infection tient le paquet à
100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, passe le même contrat sur MySQL et PostgreSQL, depuis les URL de
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et elle est sautée sans elles. Deux connexions y montrent qu'une
seconde requête attend la première, puis trouve la borne atteinte ou l'élément sur la liste : des listes créées en même
temps, dès la première d'un propriétaire, des entrées ajoutées et des membres invités en même temps, et le même élément
ajouté deux fois en même temps.

La cible de fuzz `curated-list-definition`, sous `tests/Fuzz`, donne au lecteur de listes n'importe quel JSON : une
liste est lue dans ses bornes ou refusée par `InvalidCuratedList`, ne contient aucun caractère de contrôle qu'elle ne
devrait pas, ne garde aucune espace autour de son titre et de sa description, et se relit à l'identique. La cible de
fuzz `curated-markdown-export` donne à l'export Markdown n'importe quel libellé, adresse et note : une entrée reste sur
une ligne, aucune construction ne s'échappe de son libellé ou de sa note, et le seul lien est l'adresse web absolue de
l'élément. Le banc `CuratedListsBench` mesure une liste de 1 000 entrées lue, sa dernière entrée placée en tête, les
listes qui contiennent un élément parmi deux cents, et la liste pleine exportée en Markdown et en OPML.

## Tester du code qui lit des listes

Construisez `CuratedLists` sur un `InMemoryCuratedListsStore` avec la `MockClock` de Symfony :

```php
$lists = new CuratedLists(new InMemoryCuratedListsStore(), new MockClock('2026-12-04 10:00:00'));

$list = $lists->create('ada', new ListDefinition('Best of 2026', access: Access::Closed));
$lists->add('ada', $list->id, new ItemRef('game', '1817'));

self::assertCount(1, $lists->listsContaining(null, new ItemRef('game', '1817')));
```
