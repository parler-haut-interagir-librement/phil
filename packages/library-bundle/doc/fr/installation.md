<!-- phil-dev source-sha256=3c5c6ec1017a59ae09b2901c8c9b28994d946ff1c1fabe365bd3ead7c9a96c57 -->
# Installation

```sh
composer require phil/library-bundle
```

Le bundle exige PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente, Doctrine ORM 3.7 et DBAL
4.5 ou une version plus récente, Twig et Symfony UX Twig Components. Avec Symfony Flex, la recette enregistre le bundle
et écrit sa configuration et ses routes ; sinon :

```php
// config/bundles.php
Phil\LibraryBundle\PhilLibraryBundle::class => ['all' => true],
```

## Le schéma

Avec DoctrineBundle, le bundle associe lui-même ses entités ; les migrations de l'application créent trois tables,
`phil_library_title`, `phil_library_copy` et `phil_library_loan` :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Les moments sont conservés dans des colonnes `datetime_utc_immutable`. Le code à barres d'un exemplaire est unique ;
supprimer un titre supprime ses exemplaires et leurs prêts.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les prêts d'`Ann` ne sont jamais ceux d'`ann`, et
`g-1` et `G-1` sont deux codes à barres.
`BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ;
le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_library_copy` | `barcode`, `stockroom_item` |
| `phil_library_loan` | `member` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.2

Avant la 0.3, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Le serveur réécrit les tables et retient les écritures pendant ce temps : choisissez un
moment calme pour les grandes. Chaque ligne est gardée. Sur PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Chaque prêt a gardé sa ligne, sous le membre pour qui il a
été fait : à partir de la migration, chaque membre ne voit que les siens, et les limites ne comptent que les siens.
Oublier `Ann` avant la migration a aussi enlevé le nom d'`ann` de ses prêts : le comptoir les retrouve par l'exemplaire.

L'identifiant d'un membre ne contient jamais d'espace : les espaces finales que `utf8mb4_bin` ignore ne peuvent pas en
confondre deux.

## Les routes

```yaml
# config/routes/phil_library.yaml
phil_library:
    resource: '@PhilLibraryBundle/config/routes.php'
    prefix: /library
```

Les pages du personnel exigent les rôles de `roles` — `ROLE_LIBRARIAN` par défaut —, de sorte que la sécurité de
l'application donne ce rôle à ses bibliothécaires. Sans sécurité, ces pages sont refusées à tout le monde. Voir
[Pages](pages.md).

## Les recettes du kit

Les gabarits dessinent leurs éléments avec des recettes du kit PHIL UX, installées dans l'application par le Symfony UX
Toolkit :

```sh
php bin/console ux:install alert --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install badge --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install button --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install card --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
php bin/console ux:install table --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
```

## Paquets facultatifs

| Paquet | Ce qu'il ajoute |
|---|---|
| `symfony/messenger` | Les rappels envoyés sous forme de messages que l'application gère |
| `symfony/console` | `phil:library:send-reminders` et `phil:library:forget-history` |
| `phil/privacy-bundle` | Les prêts d'un membre dans l'export et l'effacement de ses données |
| `phil/stockroom` | Les mouvements de stock des exemplaires qui sont des articles d'une réserve |
| `phil/stockroom-bundle` | La réserve dans la base de données, chaque mouvement verrouillé sur son article et gardé dans la transaction du prêt quand les deux partagent la connexion |
| `easycorp/easyadmin-bundle` | Les liens de la bibliothèque dans une interface d'administration |
| `phil/search-bundle` | Les titres dans la recherche du site, indexés par l'application |
