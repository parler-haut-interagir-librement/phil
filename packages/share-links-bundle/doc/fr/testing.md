<!-- phil-dev source-sha256=c2a929c2393c267449a96e46810b2017aa39195aca133d73f2b6be49983a082c -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : les magasins sur SQLite en mémoire, les pages sur
de vrais Twig, routage et traduction. La suite fonctionnelle, sous `tests/Functional`, démarre une petite application
avec FrameworkBundle et TwigBundle, ouvre un lien par le noyau et arrête son formulaire de mot de passe au limiteur.
Dans le monorepo, Infection tient le paquet à 100 % des mutants couverts.

## La cible de fuzz

`share-links-bundle-cookie` lit n'importe quels octets comme témoin de mot de passe d'un lien et comme préfixe lisible
de son adresse : un témoin ne donne un mot de passe que s'il a été scellé pour ce lien, et un préfixe est refusé ou se
relit tel qu'il a été donné, jamais avec une erreur.

```sh
composer fuzz -- share-links-bundle-cookie
```

## Les serveurs

Un test qui demande un vrai serveur — MySQL, PostgreSQL, Gotenberg — lit son adresse dans une variable
d'environnement et est sauté sans elle : `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_POSTGRESQL_URL` et `PHIL_GOTENBERG_URL`.
