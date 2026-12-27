<!-- phil-dev source-sha256=f284fe1a16a3e535e370ad5192eb4f75307efc94cdcda169032109bd4aea0597 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau. Le magasin Doctrine tourne sur SQLite en mémoire,
face aux mêmes tests de contrat que le magasin en mémoire. Les services tournent sur un magasin qui remet des copies,
si bien qu'un changement non enregistré est perdu comme il le serait dans une base de données. Une consultation va de
son ouverture à son résultat sur phil/poll-bundle en mémoire, et le conteneur est construit à partir du bundle seul.
Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, exécute le magasin Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est ignorée sans eux : les tables de la version précédente sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux membres qui diffèrent par la casse, les
accents ou une espace finale ne sont jamais mêlés.

## Tester le code qui utilise les idées

Fixez `store: memory` dans l'environnement de test :

```yaml
# config/packages/test/phil_ideas.yaml
phil_ideas:
    store: memory
    moderators: ['test-moderator']
```

```php
$ideas = static::getContainer()->get(Ideas::class);
$idea = $ideas->submit('member-1', 'product', 'A dark theme for the editor', 'Text.');
static::getContainer()->get(Supports::class)->support('member-2', $idea->id());
```

Le magasin en mémoire vit aussi longtemps que le conteneur : chaque test qui démarre un nouveau noyau commence sans
aucune idée. L'horloge est le service `phil_ideas.clock`, prise de l'horloge globale de Symfony quand le conteneur en a
besoin la première fois. Appelez `Symfony\Component\Clock\Clock::set(new MockClock(...))` avant le démarrage du noyau,
puis avancez cette horloge simulée pour les clés Hot et la clôture des consultations.
