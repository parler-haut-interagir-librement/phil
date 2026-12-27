<!-- phil-dev source-sha256=9727e14d0dfc6340d09aa808daa1f567fc61c9a7783e2da622f0eb2092a4b157 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit` | Les droits et les changements, chacun refusé sur un état plus ancien ; le magasin sur SQLite ; chaque page par sa route et son gabarit, pour chaque personne qui peut ou ne peut pas l'ouvrir ; la configuration, les services et la recette. |
| `tests/Functional` | Le bundle dans une application dont les espaces sont les groupes de phil/groups-bundle, décrits par la classe de l'[Installation](installation.md). |
| `tests/Integration` | Le magasin sur MySQL 8.4 et PostgreSQL 17, et quatre processus qui changent un même espace au même instant. |
| `tests/Browser` | Les pages dans Chrome : au clavier et sans JavaScript, sur 320 pixels de large, vérifiées par axe-core en anglais et en français. |

La suite d'intégration lit `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et elle est sautée sans elles. MariaDB n'est
pas encore essayé.

## Tester une application

Sans base de données, gardez les choix en mémoire :

```yaml
# config/packages/phil_spaces.yaml
when@test:
    phil_spaces:
        store: memory
```

Activez ensuite ce dont le test a besoin :

```php
self::getContainer()->get(Spaces::class)->enable(new SpaceRef('group', $groupId), 'forum');
```

La mémoire vit aussi longtemps que le noyau : un client de test qui fait plusieurs requêtes appelle d'abord
`disableReboot()`.

Testez surtout votre `SpaceKindInterface` : une personne étrangère, un membre et une personne qui gère, chacune dans un
de ses espaces et dans un autre.
