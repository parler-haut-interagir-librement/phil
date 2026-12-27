<!-- phil-dev source-sha256=24bcec4b76d0b19741d0d863de2e07af44b26a980c55a880b6b63b8963384d16 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit` | Les changements, leur verrou, leur transaction et leurs événements ; les totaux en cache ; ce qu'un lecteur voit d'un historique ; le grand livre sur SQLite, comparé à celui en mémoire ; la configuration, la recette et les traductions. |
| `tests/Functional` | Le bundle dans une application qui a phil/qa-bundle, phil/trust-levels-bundle, phil/moderation-bundle et phil/privacy-bundle : chaque page, pour tous ceux qui peuvent ou non l'ouvrir, et chaque lien. |
| `tests/Integration` | Le grand livre sur MySQL 8.4 et PostgreSQL 17, et quatre processus qui reconnaissent au même instant. |
| `tests/Browser` | Les pages dans Chrome : une correction au clavier et sans JavaScript, chaque page large de 320 pixels, vérifiée par axe-core en anglais et en français. |

La suite d'intégration lit `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et saute sans elles. MariaDB n'est pas
encore essayée.

## Tester une application

Sans base de données, gardez le grand livre en mémoire :

```yaml
# config/packages/phil_reputation.yaml
when@test:
    phil_reputation:
        store: memory
        cache: { pool: ~ }
```

```php
self::getContainer()->get(Recognitions::class)->recognize('helpful', 'member-2', 'member-1', 'answer:42');
self::assertSame(11, self::getContainer()->get(Standings::class)->of('member-1')->points);
```

La mémoire dure autant que le noyau : un client de test qui fait plusieurs requêtes appelle d'abord `disableReboot()`.
La page des votes en série reste vide avec ce stockage.

Testez surtout votre `SubjectDirectoryInterface` : une contribution devenue privée ou supprimée, lue par son auteur, par
un modérateur et par quelqu'un d'autre.
