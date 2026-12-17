<!-- phil-dev source-sha256=7b9fd94a3cc4651c755a1d36ac4abf43ec9146d4bdb287cf3bb0cc1bc394739f -->
<!-- phil-dev source-sha256=x -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit` | Les valeurs, les entités, les tranches et le curseur de la liste, les valeurs par défaut des ports, les liens de revendication sur `phil/access-links` en mémoire, la configuration. Ni noyau, ni base de données, ni réseau. |
| `tests/Functional` | Chaque parcours par un noyau avec le noyau de commerce, le catalogue, Security, Twig, les Live Components et Mailer sur un transport nul, sur un fichier SQLite : la liste et ses filtres, la page d'un produit et son JSON-LD, le panier et son témoin de connexion, le passage à la caisse jusqu'au processeur et son idempotence, le passage à la caisse en invité et la revendication, la revendication par une file qui ne contient aucune donnée personnelle (environnement `async`), le compte et son *voter*, le composant, la commande quotidienne. |
| `tests/Integration` | Les adaptateurs Doctrine sur SQLite, et sur MySQL et PostgreSQL quand `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` les nomment (`phil-dev services up`). |
| `tests/Browser` | La liste, un produit, le panier et le passage à la caisse dans un Chrome sans interface de 375 pixels de large : aucun défilement horizontal, et axe-core sur chaque page quand la suite de navigateur du kit l'a installé. |

La suite de navigateur s'exécute avec `phpunit.browser.dist.xml` et exige un chromedriver qui pilote le Chrome
installé ; elle est ignorée, avec la raison, quand aucune session ne démarre.

Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.
