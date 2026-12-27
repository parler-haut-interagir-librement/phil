<!-- phil-dev source-sha256=1312d06a90f0e1320a177c5e2289f1b423f78ca013df5101cff9d42815ff14f0 -->
# Tests

## Les tests du paquet

| Dossier | Ce qu'il exécute |
|---|---|
| `tests/Unit` | Les règles, l'écouteur et la table sur SQLite, sans noyau |
| `tests/Functional` | Une application : pages, erreurs, fragments, comptes, caches, un hôte par langue |
| `tests/Integration` | La table sur MySQL, MariaDB et PostgreSQL, à `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL` et `PHIL_TEST_POSTGRESQL_URL` ; sautés sans elles |
| `tests/Browser` | Le sélecteur et l'offre dans Chrome, au clavier et avec axe-core ; sautés sans chromedriver |

## Tester une application

Un test choisit sa langue comme un navigateur : par l'adresse de la page, par l'en-tête `Accept-Language`, ou par le
témoin `phil_locale`.

```php
$client->request('GET', '/', server: ['HTTP_ACCEPT_LANGUAGE' => 'fr-CA']);
self::assertSelectorExists('html[lang="fr"]');
```

Le formulaire du sélecteur a besoin de l'en-tête qu'écrit un navigateur :

```php
$client->request('POST', '/locale/choose', ['locale' => 'en', '_target' => '/'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
self::assertResponseRedirects('/');
```
