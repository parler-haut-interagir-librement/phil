<!-- phil-dev source-sha256=6a1619347d202c15f695fa83ceddd611ede131031521577e229865544bbcc65d -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| Horodatage et auteur | Des entités horodatées et nommées à leur persistance et à leur modification, l'instant de l'horloge relu en UTC, personne de connu, des valeurs données gardées, des entités sans comportement laissées en paix |
| Suppression douce | Une suppression gardée comme date, les données d'origine que garde l'unité de travail, le filtre actif et inactif, la restauration, une seconde suppression qui efface pour de bon, une entité qui a son propre `deletedAt` laissée visible ; une ligne supprimée en douceur qui bloque par sa contrainte d'unicité une inscription avec la même adresse jusqu'à son effacement ou sa purge, un index unique partiel qui la laisse de côté, et `find()` qui la sert depuis la carte d'identité au-delà du filtre |
| Désactivation | Éteindre et rallumer, la date gardée accordée, des dates données gardées, le filtre actif et inactif, une entité sans colonne à elle laissée visible |
| Propriétaire | Les identifiants refusés et acceptés, le propriétaire donné à la persistance, gardé à la modification, transféré, personne de connu, l'effaceur sur les tables et les sous-classes |
| Publication | La machine à états avec ses dates, une transition refusée, une date donnée gardée, d'autres sujets et d'autres places laissés en paix |
| Slug | Fait une fois, numéroté, des slugs donnés rendus uniques, refait, les lignes cachées par les filtres comptées, coupé à la colonne, les tables héritées, chaque numéro pris, le dernier numéro essayé |
| Versions | La nouvelle version après un gel, ce qui n'en crée pas, le gel de ce qui est en attente, la liste et sa limite, le retour en arrière, le droit de le faire, un numéro inconnu, un état non mappé, des champs personnels laissés de côté, scellés sous leur contexte ou gardés, un champ scellé sans chiffrement ; l'algorithme écrit à côté d'une valeur scellée et lié à son contexte, un ancien chiffrement qui ouvre et ne scelle jamais, un nom inconnu, échangé ou mal formé refusé, deux chiffrements d'un même nom, une valeur scellée avant le nom ouverte par le premier chiffrement qui l'ouvre |
| Effacement | L'auteur et le propriétaire sur chaque gestionnaire d'entités, une fois par connexion, une transaction par connexion annulée en cas d'échec, les entités périmées détachées et les régions du cache évincées ; les versions d'une personne caviardées dans la ligne brute, par propriétaire, par auteur et par celui qui les a figées, une seconde exécution, le retour en arrière refusé vers une version caviardée ou plus ancienne, un enregistrement caviardé, les versions écrites avant retirées par lots, une valeur scellée gardée ; aucun nom écrit pendant que l'auteur est suspendu, des périodes imbriquées et en échec ; une ligne supprimable en douceur gardée entière par une première suppression, puis purgée |
| Collation | Les clés de chaque comportement en `utf8mb4_bin` dans le schéma généré pour MySQL et MariaDB, la collation par défaut sur SQLite, un champ mappé sous un autre type ou non mappé laissé en paix, les options qu'un champ a déjà gardées |
| Identifiant daté | Un UUID v7 de l'heure de l'horloge, un identifiant donné gardé, tout le reste refusé, l'ordre de création, l'ordre des clés selon le temps à travers les années et les mois, une période trouvée entre les bornes de sa première milliseconde et de la première qui la suit |
| Positions | La fin du groupe pour un enregistrement sans position, des positions données gardées, des groupes de colonnes, d'énumérations et de relations, les déplacements avant, après, en tête et à la fin, les lignes verrouillées avant chaque déplacement, les enregistrements chargés qui suivent, les groupes refusés |
| Traduction | Des lignes créées vides, jamais recopiées, lues entières le long d'une chaîne, les lignes en attente et retirées, les locales d'un enregistrement, une liste en une requête par classe et par tranche, l'index unique, les slugs et les versions par locale, les mappages et les traductions refusés |
| Arbres | Des chemins d'identifiants venus de la base et de l'appelant, les racines, les enfants, les descendants, les ancêtres, la hiérarchie et son ordre, des branches déplacées avec des descendants chargés ou non, des déplacements en un seul vidage, les jokers de LIKE dans les identifiants, échappés dans la requête pour qu'une autre branche ne soit jamais chargée, des nœuds sans chemin, les places refusées |

```sh
vendor/bin/phpunit packages/doctrine-behaviours/tests
```

## Vrais serveurs

`tests/Integration` exécute ce qui dépend d'une base de données, la graphie du vrai, un instant écrit et relu en UTC,
le `IN` des slugs, l'état en JSON, les clés `guid` et une période trouvée par elles, l'effaceur, les versions d'un propriétaire caviardées dans leur colonne JSON, les traductions lues le long d'une chaîne et gardées une
par locale, et les déplacements qui s'attendent dans un groupe mais pas d'un groupe à l'autre, sur MySQL et PostgreSQL,
quand `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` sont définies. Sans elles, les tests sont ignorés.

```sh
vendor/bin/phil-dev services up
eval "$(vendor/bin/phil-dev services env)"
vendor/bin/phpunit packages/doctrine-behaviours/tests/Integration
```

## Bancs d'essai

Les sujets phpbench sous `tests/Benchmark` mesurent les chemins critiques à plusieurs tailles. À la racine du
monodépôt :

```sh
composer bench -- packages/doctrine-behaviours/tests/Benchmark
```
