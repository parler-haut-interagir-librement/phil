<!-- phil-dev source-sha256=b690979755b503f66908044de04b053d475f8db3de7439c426b345c9f473906a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : le dépôt Doctrine est
testé sur une base SQLite en mémoire. La suite fonctionnelle, sous `tests/Functional`, démarre une application avec
FrameworkBundle, DoctrineBundle sur SQLite et le bundle, puis suit un contrat de son brouillon à son certificat et lance
la commande quotidienne. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, exécute les dépôts Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : les tables de la version précédente y sont
migrées avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse, les
accents ou une espace finale ne sont jamais mêlés.

La cible de fuzz `contract-signing-token` lit n'importe quels octets comme le jeton d'un lien de signature : refusé, ou
relu tel quel, 43 caractères base64url. La cible de fuzz `contract-template-html` remplit n'importe quel corps HTML avec
n'importe quelle valeur : le document contient exactement les `<` du corps.
