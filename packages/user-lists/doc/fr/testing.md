<!-- phil-dev source-sha256=f4ea126b076fedc8f1ad88a4efeb4fa3b5dffcdab6db494e4c4b4eba24b3a8a9 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : les identifiants, la
lecture stricte d'une liste et ses bornes, qui voit et qui modifie une liste, les membres mis sur une liste un à un ou
cent à la fois, tous ou aucun, la règle d'ajout et quand elle est consultée, les limites, les destinataires, les listes
où figure un membre, les membres des listes exclusives, l'export, l'oubli d'un membre, les événements, et le contrat
des magasins, en mémoire et sur SQLite, avec les lignes que verrouille le magasin DBAL. Dans le monodépôt, Infection
tient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, passe le même contrat sur MySQL et PostgreSQL, depuis les URL de
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et elle est sautée sans elles. Deux connexions y montrent qu'une
seconde requête attend la première, puis trouve la borne atteinte : des listes créées en même temps, dès la première
d'un propriétaire, et des membres mis sur une liste en même temps.

La cible de fuzz `list-definition`, sous `tests/Fuzz`, donne au lecteur de listes n'importe quel JSON : une liste est
lue dans ses bornes ou refusée avec `InvalidUserList`, ne contient aucun caractère de contrôle qu'elle ne devrait pas,
ne garde pas d'espaces autour de son titre et de sa description, et se relit pareille. Le banc `UserListsBench` mesure
la lecture d'une liste de 5 000 membres, cent membres mis à la fois sur une nouvelle liste, les listes où figure un
membre parmi cent, et les membres de cinquante listes exclusives rassemblés.

## Tester du code qui lit des listes

Construisez `UserLists` sur un `InMemoryUserListsStore` avec la `MockClock` de Symfony :

```php
$lists = new UserLists(new InMemoryUserListsStore(), new MockClock('2026-12-04 10:00:00'));

$list = $lists->create('ada', new ListDefinition('Friday table'));
$lists->add('ada', $list->id, 'bob');

self::assertSame(['bob'], $lists->recipientsOf('ada', $list->id));
```
