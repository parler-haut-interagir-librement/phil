<!-- phil-dev source-sha256=934db73c2479936a489eae2267eec1034b64ecc850bd074540eb8a18b0656438 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

Quatre cibles de fuzz vivent dans `tests/Fuzz` :

- `dictionary-spelling` vérifie n'importe quels octets comme un mot saisi et s'assure que la vérification se termine
  sans erreur, garde le mot tel que saisi, et n'offre que des mots de la liste à deux modifications au plus ;
- `dictionary-ipa` vérifie n'importe quels octets comme une prononciation : refusée seulement hors UTF-8, et chaque
  signe inattendu nommé dans sa propre grappe ;
- `dictionary-hunspell` lit n'importe quels octets comme un fichier d'affixes Hunspell : lu ou refusé avec
  `InvalidLexicalData`, et les mots ensuite vérifiés et corrigés sans erreur ;
- `dictionary-wiktextract` lit n'importe quels octets comme une ligne d'une extraction de Wiktextract : une entrée
  qui renvoie à sa page, ou un rejet, jamais une erreur.

Un test qui a besoin d'un vrai serveur — MySQL, PostgreSQL, Gotenberg — lit son URL dans une variable d'environnement
et est ignoré sans elle : `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_POSTGRESQL_URL` et `PHIL_GOTENBERG_URL`.

Un test qui appelle un service HTTP est marqué `#[UseRecord]` et rejoue, hors ligne, le fichier HAR versionné à côté de
lui ; `SYMFONY_HTTP_RECORDER=record` l'enregistre de nouveau contre le vrai service, avec ses secrets masqués.
