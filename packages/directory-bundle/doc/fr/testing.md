<!-- phil-dev source-sha256=bf40c233b78a8764d219c410652196b57167809b3aeadab888b372a5cbbe676a -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `Listing` | Le genre et l'auteur fixés une seule fois, les rédacteurs et leurs bornes, qui peut modifier, un utilisateur effacé oublié, fermée puis rouverte, la clé et la date d'une importation |
| Les demandes, les refus, les signalements | Demandés, retirés, acceptés et refusés une seule fois ; ce que devient l'auteur précédent ; une preuve gardée jusqu'au jour où sa durée finit, puis effacée ; ce que montre une fiche cachée par la modération ; ce qu'une exportation donne et qu'un effacement retire |
| Les fiches par distance | L'ordre et les bornes, une ville trouvée, inconnue ou en panne ; le contrôleur Stimulus, sous l'exécuteur de tests de Node (`tests/js`) |
| Les six pipelines | L'association, la fusion et la normalisation du contact, de l'adresse, de la position, des fiches liées, de ce que le genre ajoute et du rédacteur, une demi-position |
| Les relations | `Relations` par clé et par genre, une relation nommée comme un genre, les titres de `RelatedListings`, la forme de `related` refusée lorsqu'elle n'est pas faite de listes par relation |
| `BinaryKeysListener` | `genre`, `author`, `import_key` et `edited_by` en `utf8mb4_bin` dans le schéma généré pour MySQL et MariaDB avec l'écouteur de mappage de content-bundle, la collation par défaut sur SQLite, où des valeurs qui ne diffèrent que par la casse ou l'accent sont quatre lignes, les options qu'un champ a déjà conservées, `editedBy` laissé tel quel lorsqu'il n'est pas mappé, une autre entité laissée telle quelle, et l'écouteur exécuté après l'écouteur de mappage dans le noyau de test |
| Ce qu'un genre ajoute | `GenreData` avec et sans chaque bundle ; dans une application, le formulaire, la page, les refus, la liste coupée par catégorie, les catégories qui suivent ce qui est publié et une fusion |
| Les cartes de contact et les prix | Le formulaire sans JavaScript : ordre, retrait, erreurs sur leur champ ; les cartes réservées jamais sur une page publique ; une carte exportée à sa personne et effacée de toutes les versions ; montants exacts, zéro refusé |
| Les fiches fermées | Qui le dit, le jour refusé lorsqu'il est à venir, la page, les listes, un genre qui les laisse de côté |
| Un moment choisi | Une fiche publiée puis retirée par la commande de `phil/scheduled-transitions-bundle` : la liste, la catégorie, la page, les fiches liées, le plan du site et la recherche, avant et après ; un brouillon modifié depuis reste hors ligne ; la recherche ne trouve pas une fiche non listée |
| L'adresse et la fiche de contact | Montrées pour un genre qui le demande, pas pour un autre ; aucune section quand il n'y a rien |
| L'importation | Les adresses, les personnes et les dates gardées en deux langues, chaque refus, la même importation relancée, les relations, la mémoire bornée |
| La configuration et les services | L'arbre, les valeurs par défaut, les services, ce qui est ajouté au préalable et quand |
| `DirectoryRoutes` | Les routes de chaque genre, leurs noms, leurs méthodes et leurs contraintes |
| `ListingVoter`, `Actors` | Chaque attribut pour l'auteur, un rédacteur, un inconnu, un administrateur et une personne non connectée |
| Un répertoire dans une application | La rédaction, la modification en tant que rédacteur, le brouillon conservé, la publication, l'historique, un ancien *slug* redirigé, le plan du site, un *slug* déjà pris, les pages d'un genre, une fiche sans *slug* laissée de côté, les fiches liées des deux côtés et leurs vérifications, les fiches qui en nomment une recherchées parmi les lignes actives, un utilisateur effacé, une demande de vie privée qui exporte puis efface ce qu'un utilisateur a écrit, et rien de lui resté dans les lignes brutes selon `AssertsRawErasure` de `phil/privacy-bundle`, un répertoire plus grand qu'un lot effacé avec les entités de l'appelant toujours gérées, une fiche gardée hors des moteurs de recherche puis non listée : le plan du site, la liste de son genre, les fiches liées, ses directives aux robots et qui peut décider |

Une suite fonctionnelle démarre un noyau avec FrameworkBundle, DoctrineBundle sur un fichier SQLite, TwigBundle,
content-bundle et le bundle, avec les services de sécurité construits à la main : `DirectoryBundleTest` se connecte en
définissant un jeton et parcourt chaque page avec le BrowserKit. `GenreDataTest` et `ImportTest` utilisent un second noyau,
`GenreDataApp`, avec `phil/custom-fields-bundle`, `phil/taxonomy-bundle` et `phil/opening-hours-bundle` : le premier n'en
a aucun.

```sh
vendor/bin/phpunit packages/directory-bundle/tests
```

La suite `tests/Integration` exécute `BinaryKeysListener` sur un vrai MySQL 8.4 et un vrai PostgreSQL 17 : les fiches des
auteurs `ann`, `Ann`, `ANN` et `ánn`, dans des genres de mêmes noms, et les versions qu'ils ont écrites, sont chacune
trouvées par leur seul auteur, genre et rédacteur, et sur MySQL les quatre colonnes sont en `utf8mb4_bin` et les tables
de la version précédente l'atteignent par le diff du schéma. `MySqlScheduledListingTest` et
`PostgreSqlScheduledListingTest` y publient une fiche à un moment choisi ; `MySqlUpgradeTest` et `PostgreSqlUpgradeTest`
amènent à cette version des tables et des fiches écrites par la 0.4.2, avec les instructions
d'[Installation](installation.md#mise-à-niveau-depuis-04), dans une base à eux. Le test de chaque serveur lit son URL dans
`PHIL_TEST_MYSQL_URL` ou `PHIL_TEST_POSTGRESQL_URL` et est ignoré sans elle :

```sh
PHIL_TEST_MYSQL_URL='mysql://phil:phil@127.0.0.1:13306/phil_test?serverVersion=8.4' \
PHIL_TEST_POSTGRESQL_URL='postgresql://phil:phil@127.0.0.1:15432/phil_test?serverVersion=17' \
vendor/bin/phpunit packages/directory-bundle/tests/Integration
```

## Bancs d'essai

`DirectoryBench` démarre l'application fonctionnelle sur SQLite en mémoire et lit les fiches liées et les fiches
publiées d'un genre, avec 10, 100 et 500 GN. Depuis la racine du monodépôt :

```sh
composer bench -- packages/directory-bundle/tests/Benchmark
```
