<!-- phil-dev source-sha256=b876b74b5a2d9472fb0e8e78346eb651b89ffe5e6c287450acd99e13721e3b56 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : la configuration et le
câblage, `ContentAccess` avec ses fournisseurs, le cache des droits, le visiteur issu des jetons, le *voter*, les
fonctions Twig dans un environnement qui leur est propre, les réponses HTTP, la commande sur des fichiers temporaires,
et les abonnements sur des dépôts simulés.

La suite fonctionnelle, sous `tests/Functional`, exécute le bundle dans une application de FrameworkBundle,
SecurityBundle et TwigBundle, avec des utilisateurs en mémoire, une horloge que les tests déplacent, une source de
droits et un fournisseur de faits autoconfigurés, et deux pages : un article public mis en cache pour tous, un aperçu
sans sa partie réservée, une leçon ouverte par un fait, un contenu caché auquel on répond comme à un contenu absent, les
droits lus une fois par requête.

Le banc d'essai, `tests/Benchmark/ListPageBench.php`, décide mille contenus pour un membre — des contenus publics, des
contenus pour une fonctionnalité, des contenus ouverts par un fait — avec les droits d'une source de cinquante lus une
fois pour la page, comme le fait un catalogue :

```sh
composer bench
```

Dans le monodépôt, Infection tient le paquet à 100 % de mutants couverts.
