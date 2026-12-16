<!-- phil-dev source-sha256=f6868b16cd6a2d99c17afc1506c6819379b947e03a1b5da9b282fadc3eba1754 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur de base de données et sans réseau : le magasin sur
SQLite en mémoire, les lectures sur un client HTTP factice derrière phil/safe-http et un résolveur du test, les pages
sur les vrais gabarits, routes et catalogues avec la bibliothèque en mémoire, la configuration, les revérifications et
leur grâce, les demandes de vie privée et la recette. Dans le monodépôt, Infection tient le paquet à 100 % des mutants
couverts.

La suite fonctionnelle, sous `tests/Functional`, démarre une petite application avec FrameworkBundle, DoctrineBundle,
SecurityBundle et TwigBundle : les tables par le schéma de l'ORM, un compte déclaré automatisé puis retiré, un domaine
prouvé par son enregistrement, une adresse privée jamais lue, une marque accordée par un vérificateur et refusée à un
autre membre.

Un test qui a besoin d'un vrai serveur lit son URL dans une variable d'environnement et est sauté sans elle :
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` font tourner le magasin sur MySQL 8.4 et PostgreSQL 17 — les
instants, l'index unique dans une transaction, les identifiants distincts par la casse et l'accent, la plus longue
déclaration, le tour complet de la bibliothèque.

## Tester une application

Mettez `store: memory` dans l'environnement de test, et donnez à `dns.resolver` un service du test qui répond les
enregistrements qu'on lui a donnés. Les lectures passent par le `http_client` de l'application : un `MockHttpClient` à
sa place répond les pages, mais phil/safe-http résout d'abord l'hôte, alors le test prend un hôte que le système
résout, ou une IP publique.
