<!-- phil-dev source-sha256=2f160adff855bc16cebf13836a01c3084ee9d9183eda699a067185021070ff70 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : le magasin Doctrine tourne sur SQLite en mémoire,
le conteneur est construit à partir du bundle seul, les formulaires sur la fabrique de `symfony/form`, et le gabarit sur
un environnement Twig avec les traductions du bundle. Elle couvre le déroulement sur le magasin, les lignes que le
bundle n'écrit jamais, l'export et l'effacement, et la recette Flex. Dans le monodépôt, Infection tient le paquet à
100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, fait tourner le magasin sur MySQL 8.4 et PostgreSQL 17 quand
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` les nomment (`phil-dev services up`), et est sautée sinon : une
version et un long texte rendus entiers, le déroulement et sa seule version validée, des identifiants qui diffèrent par
la casse gardés distincts — la collation binaire et le MEDIUMTEXT sont vérifiés sur MySQL —, et un enregistrement dans
la transaction de l'application. Ses tables prennent le préfixe `phil_easy_read_t_`.

```sh
eval "$(vendor/bin/phil-dev services env)"
vendor/bin/phpunit packages/easy-read-bundle/tests/Integration
```

## Tester le code qui emploie les versions

Réglez `store: memory` dans l'environnement de test : les versions vivent dans le processus, et aucune table n'est
nécessaire.

```yaml
# config/packages/test/phil_easy_read.yaml
phil_easy_read:
    store: memory
```

Puis menez le déroulement par le service public `EasyRead`, comme le fait l'application :

```php
$easyRead = static::getContainer()->get(EasyRead::class);
$version = $easyRead->draft('ana', new ContentRef('page', '7'), 'r1', Level::PlainLanguage, 'fr', new Audience('Parents', ['Long sentences']), 'Lisez la lettre.');
$easyRead->submit($version->id);
$easyRead->review('bob', $version->id, ReviewerRole::Editor, true);
```
