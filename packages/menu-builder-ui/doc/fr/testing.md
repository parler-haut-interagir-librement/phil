<!-- phil-dev source-sha256=3932ec5f59e3bfc995a696297b29817ef06a265fa2dee1ebe22ad13d259b3534 -->
<!-- phil-dev source-sha256=0 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests/Unit tests/Integration tests/Functional
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans serveur et sans réseau ; son dépôt est sur SQLite, en
mémoire. `tests/Integration` enregistre des menus sur les serveurs que nomment `PHIL_TEST_MYSQL_URL` et
`PHIL_TEST_POSTGRESQL_URL`, à deux personnes en même temps aussi, et est ignorée sans elles. Elle compare également, avec
Node.js, chaque déplacement du script au même déplacement sur le serveur. `tests/Functional` modifie des menus dans une
application installée comme le dit [Installation](installation.md).

`tests/Browser` conduit l'éditeur dans un Chrome sans fenêtre, avec symfony/panther, sous une Content Security Policy
stricte : sans script, avec les boutons, les flèches du clavier, une souris et un doigt, de droite à gauche, et axe-core
sur chaque page. Depuis le monodépôt :

```sh
vendor/bin/phpunit --configuration=phpunit.browser.dist.xml packages/menu-builder-ui/tests/Browser
```

Elle est ignorée sans un chromedriver qui convient au Chrome installé, et en partie sans les paquets de la suite de
navigateur de `phil/ux-kit-bundle` (`npm ci` dans son dossier `tests/Browser`).

Une cible de fuzz, `outline-json`, lancée par `phil-dev fuzz`, lit n'importe quels octets comme un menu enregistré : il
est lu, ou refusé avec l'exception du paquet, rien d'autre.

## Tester vos destinations

Dans une application, testez d'abord votre `DestinationProvider` : `find()` doit rendre chaque destination que `offer()`
a donnée, avec le même identifiant, et aucune pour une page qui n'est plus publiée.
