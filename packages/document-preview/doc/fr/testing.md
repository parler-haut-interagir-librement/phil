<!-- phil-dev source-sha256=9d63672dc975d974606959266c7826aeaf3a2f76393837f3e4e0c450f402fa34 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

La cible de fuzz `document-preview-format`, dans `tests/Fuzz`, lit toute entrée comme les premiers octets d'un fichier
sous chaque nom que le paquet connaît, et vérifie qu'elle est refusée par null seulement, et ne reçoit un format que
s'il est celui que nomme son nom et que ses octets portent la signature de ce format. La cible
`document-preview-image-size` lit toute entrée comme l'en-tête d'une image de page, et vérifie qu'elle ne reçoit une
taille qu'en PNG ou en JPEG, jamais une taille nulle, et jamais d'erreur.

Le générateur Gotenberg est testé deux fois : contre le `MockHttpClient` de Symfony dans la suite unitaire, et contre un
vrai Gotenberg 9 dans `tests/Integration`, donné par `PHIL_GOTENBERG_URL` : un DOCX converti, ses pages comptées et
dessinées, puis gardé sur disque et rendu depuis le magasin.

Les décisions du contrôleur Stimulus, gardées dans `assets/src/viewer.js`, sont testées par l'exécuteur de tests de
Node :

```sh
node --test tests/js
```

Un test qui a besoin d'un vrai serveur — MySQL, PostgreSQL, Gotenberg — lit son URL dans une variable d'environnement
et est ignoré sans elle : `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_POSTGRESQL_URL` et `PHIL_GOTENBERG_URL`.

Un test qui appelle un service HTTP est marqué `#[UseRecord]` et rejoue, hors ligne, le fichier HAR versionné à côté de
lui ; `SYMFONY_HTTP_RECORDER=record` l'enregistre de nouveau contre le vrai service, avec ses secrets masqués.
