<!-- phil-dev source-sha256=a83be34144fbcb4ea434db19b38e767bdc99fce7c04f624df2524aa9c86c6e38 -->
# Installation

| Prérequis | Version | Pourquoi |
|---|---|---|
| PHP | 8.5 ou plus récent | Le plancher que déclare le bundle |
| `phil/content-bundle` | ^0.1@dev | Les fiches sont des contenus : versions, flux de travail, routes |
| `phil/contact-bundle`, `phil/address-bundle`, `phil/geo-bundle` | ^0.2.4@dev, ^0.2.5@dev, ^0.3.1@dev | La fiche de contact, l'adresse et la position d'une fiche, leurs colonnes et leurs types de formulaire |
| `phil/ddd-bundle` | ^0.1@dev | L'identifiant d'une fiche et son type Doctrine |
| `phil/sitemap` | ^0.1@dev | Le fournisseur du plan du site, recueilli lorsque `phil/sitemap-bundle` est installé |
| `phil/indexing-consent` | ^0.1@dev | Qui trouve une fiche, comme son auteur en décide |
| `doctrine/orm`, `doctrine/dbal` | ^3.7, ^4.5 | Les trois tables ; la plateforme de la connexion, que lit `BinaryKeysListener` |
| `symfony/form`, `symfony/routing`, `symfony/http-kernel` | ^8.2 | Les formulaires, les routes et le contrôleur |
| `symfony/translation-contracts` | ^3.8 | Les erreurs que les formulaires ajoutent, dans la langue de la personne |
| `symfony/security-core` | ^8.2 | La personne connectée, et le *voter* |
| `symfony/console` | ^8.2 | La commande qui efface les vieilles preuves des demandes ([Les demandes](claims-and-reports.md#ce-quune-demande-garde)) |
| `symfony/workflow`, `psr/clock`, `psr/event-dispatcher` | ^8.2.2, ^1.0, ^1.0 | La publication que suivent les catégories ; la date d'une nouvelle fiche ; les événements qu'une application écoute |
| `phil/custom-fields-bundle`, `phil/taxonomy-bundle`, `phil/opening-hours-bundle` | facultatifs : ^0.2, ^0.2.2, ^0.2.2 | Ce qu'un genre ajoute : champs, catégories, heures d'ouverture ([Configuration](configuration.md#ce-quun-genre-ajoute)) |
| `phil/money-bundle` | facultatif : ^0.2.3 | Les prix d'un genre ([Fiches](listings.md#les-prix)) |
| `phil/scheduled-transitions-bundle` | facultatif : ^0.3 | Les fiches publiées et retirées à un moment choisi ([Fiches](listings.md#publier-et-retirer-à-un-moment-choisi)) |
| `phil/moderation-bundle` | facultatif : ^0.6 | Les fiches signalées comme n'étant plus à jour ([Les signalements](claims-and-reports.md#les-signalements)) |
| `phil/search-bundle` | facultatif : ^0.6 | La recherche du site, qui laisse de côté les fiches non listées |
| `twig/twig` | ^3.21 | Les pages |

```sh
composer require phil/directory-bundle
```

```php
// config/bundles.php
return [
    // ...
    Phil\ContentBundle\PhilContentBundle::class => ['all' => true],
    Phil\ContactBundle\PhilContactBundle::class => ['all' => true],
    Phil\AddressBundle\PhilAddressBundle::class => ['all' => true],
    Phil\GeoBundle\PhilGeoBundle::class => ['all' => true],
    Phil\DirectoryBundle\PhilDirectoryBundle::class => ['all' => true],
];
```

## Ce que le bundle ajoute au préalable

Lorsque l'extension est enregistrée, le bundle ajoute au préalable :

- à `doctrine` : l'association par attributs `PhilDirectory` de `src/Domain/Model` ;
- à `phil_content` : `Listing` comme racine de contenu, sous la clé de ressource `listing`.

L'identifiant `ListingId` a l'`IdentifierType` de `phil/ddd-bundle`, enregistré sous le nom de sa classe : le bundle
l'étiquette et lance la passe qui l'enregistre, et la colonne `id` d'une fiche ne nomme aucun type.

L'application crée les tables avec ses propres migrations. La table des fiches garde qui trouve une fiche dans deux
colonnes, `indexing` (`listed` par défaut) et `site_listed` (vrai par défaut), pour qu'une migration les ajoute aux
lignes existantes sans changer ce qu'elles montrent.

### Collation des clés

**Le genre, l'auteur et celui qui a écrit une version se comparent octet par octet**, comme PHP les compare. Un
identifiant d'utilisateur peut mêler les casses : une requête sur `author` pour `Ann` — la liste des fiches d'un
utilisateur dans une application — ne renvoie jamais celles de `ann`, et effacer `Ann` ne vide jamais `edited_by` sur
les versions qu'`ann` a écrites. Le bundle écrit les genres en ASCII minuscule ; une ligne écrite en dehors de lui dans
le genre `Podcast` ou `pódcast` n'est jamais listée sous `podcast`. `BinaryKeysListener` donne à ces colonnes la
collation binaire lorsque l'ORM charge les métadonnées de `Listing`, et de toute classe qui implémente
`EditedByCapable`, sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les plateformes. `edited_by` est
mappé par l'écouteur de mappage de content-bundle sur le même événement : le bundle enregistre `BinaryKeysListener`
après lui, avec une priorité plus basse.
Les clés des lignes d'une fiche — langue et étape — sont celles de content-bundle, qui leur donne la même collation.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_directory_listing` | `genre`, `author`, `import_key` |
| `phil_directory_listing_dimension` | `edited_by` |
| `phil_directory_claim` | `claimant` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`, selon la
plateforme de la connexion : la collation par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents.
Les collations par défaut de PostgreSQL sont déterministes, égales seulement quand les octets le sont, et SQLite compare
les octets : leurs colonnes gardent la valeur par défaut.

#### Mise à niveau depuis 0.1

Les tables d'une installation 0.1 sur MySQL ou MariaDB gardaient la collation de la connexion.
`doctrine:migrations:diff` écrit la migration qui amène `genre`, `author` et `edited_by` à `utf8mb4_bin` ; exécutez-la
avec `doctrine:migrations:migrate`. À la main, selon la plateforme :

```sql
-- MySQL and MariaDB
ALTER TABLE phil_directory_listing
    MODIFY genre VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
    MODIFY author VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension
    MODIFY edited_by VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL;
-- PostgreSQL: nothing to run, the default collation is deterministic.
-- SQLite: nothing to run, the columns compare bytes.
```

Le changement ne fait que distinguer davantage les valeurs ; aucune de ces colonnes ne fait partie d'une clé unique. Il
sépare ce que la collation insensible à la casse réunissait : un genre ou un auteur qu'une recherche dans une autre
casse trouvait cesse de correspondre dès la migration. Avant de migrer, listez les auteurs et les rédacteurs de versions
écrits dans plus d'une casse :

```sql
SELECT author, COUNT(*) AS row_count FROM phil_directory_listing
GROUP BY author HAVING COUNT(DISTINCT CAST(author AS BINARY)) > 1;
SELECT edited_by, COUNT(*) AS row_count FROM phil_directory_listing_dimension
GROUP BY edited_by HAVING COUNT(DISTINCT CAST(edited_by AS BINARY)) > 1;
```

Chaque ligne est un utilisateur sous plusieurs orthographes. Gardez-les séparées quand ce sont deux utilisateurs, ou
ramenez les lignes à l'orthographe de l'identifiant d'utilisateur par un `UPDATE` avant la migration.

#### Mise à niveau depuis 0.4

La version 0.5 ajoute six colonnes à la table des fiches et sept à la table de leurs lignes, et crée la table des
demandes, vide tant qu'aucun genre n'active [`claims`](claims-and-reports.md#les-demandes). Aucune ligne n'est réécrite.
Après `composer update`, avec une copie de sûreté de la base :

```sh
bin/console doctrine:migrations:diff      # writes the migration: read it
bin/console doctrine:migrations:migrate
bin/console cache:clear
```

Migrez avant que le nouveau code réponde aux visiteurs : il lit les nouvelles colonnes. La migration contient aussi ce que
change la nouvelle version de `phil/content-bundle`. À la main, selon la plateforme :

```sql
-- MySQL and MariaDB
ALTER TABLE phil_directory_listing
    ADD closed TINYINT DEFAULT 0 NOT NULL,
    ADD closed_on DATE DEFAULT NULL,
    ADD created_at DATETIME DEFAULT NULL,
    ADD import_key VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
    ADD hidden TINYINT DEFAULT 0 NOT NULL,
    ADD confirmed_at DATETIME DEFAULT NULL;
CREATE UNIQUE INDEX phil_directory_listing_import ON phil_directory_listing (import_key);
ALTER TABLE phil_directory_listing_dimension
    ADD fields JSON DEFAULT NULL,
    ADD categories JSON DEFAULT NULL,
    ADD opening_hours JSON DEFAULT NULL,
    ADD contacts JSON DEFAULT NULL,
    ADD prices JSON DEFAULT NULL,
    ADD refusal_reason LONGTEXT DEFAULT NULL,
    ADD refused_at DATETIME DEFAULT NULL;
CREATE TABLE phil_directory_claim (
    id BINARY(16) NOT NULL,
    listing_id BINARY(16) NOT NULL,
    claimant VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    status VARCHAR(16) NOT NULL,
    waiting TINYINT DEFAULT NULL,
    proof LONGTEXT DEFAULT NULL,
    reason LONGTEXT DEFAULT NULL,
    asked_at DATETIME NOT NULL,
    decided_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id)
);
CREATE UNIQUE INDEX phil_directory_claim_person ON phil_directory_claim (listing_id, claimant, waiting);
CREATE INDEX phil_directory_claim_claimant ON phil_directory_claim (claimant);
CREATE INDEX phil_directory_claim_waiting ON phil_directory_claim (status, asked_at);
CREATE INDEX phil_directory_claim_decided ON phil_directory_claim (decided_at);

-- PostgreSQL
ALTER TABLE phil_directory_listing
    ADD closed BOOLEAN DEFAULT false NOT NULL,
    ADD closed_on DATE DEFAULT NULL,
    ADD created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    ADD import_key VARCHAR(255) DEFAULT NULL,
    ADD hidden BOOLEAN DEFAULT false NOT NULL,
    ADD confirmed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL;
CREATE UNIQUE INDEX phil_directory_listing_import ON phil_directory_listing (import_key);
ALTER TABLE phil_directory_listing_dimension
    ADD fields JSON DEFAULT NULL,
    ADD categories JSON DEFAULT NULL,
    ADD opening_hours JSON DEFAULT NULL,
    ADD contacts JSON DEFAULT NULL,
    ADD prices JSON DEFAULT NULL,
    ADD refusal_reason TEXT DEFAULT NULL,
    ADD refused_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL;
CREATE TABLE phil_directory_claim (
    id UUID NOT NULL,
    listing_id UUID NOT NULL,
    claimant VARCHAR(255) NOT NULL,
    status VARCHAR(16) NOT NULL,
    waiting BOOLEAN DEFAULT NULL,
    proof TEXT DEFAULT NULL,
    reason TEXT DEFAULT NULL,
    asked_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
    decided_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
    PRIMARY KEY (id)
);
CREATE UNIQUE INDEX phil_directory_claim_person ON phil_directory_claim (listing_id, claimant, waiting);
CREATE INDEX phil_directory_claim_claimant ON phil_directory_claim (claimant);
CREATE INDEX phil_directory_claim_waiting ON phil_directory_claim (status, asked_at);
CREATE INDEX phil_directory_claim_decided ON phil_directory_claim (decided_at);

-- SQLite
ALTER TABLE phil_directory_listing ADD COLUMN closed BOOLEAN DEFAULT 0 NOT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN closed_on DATE DEFAULT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN created_at DATETIME DEFAULT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN import_key VARCHAR(255) DEFAULT NULL;
CREATE UNIQUE INDEX phil_directory_listing_import ON phil_directory_listing (import_key);
ALTER TABLE phil_directory_listing_dimension ADD COLUMN fields CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN categories CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN opening_hours CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN contacts CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN prices CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN hidden BOOLEAN DEFAULT 0 NOT NULL;
ALTER TABLE phil_directory_listing ADD COLUMN confirmed_at DATETIME DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN refusal_reason CLOB DEFAULT NULL;
ALTER TABLE phil_directory_listing_dimension ADD COLUMN refused_at DATETIME DEFAULT NULL;
CREATE TABLE phil_directory_claim (id BLOB NOT NULL, listing_id BLOB NOT NULL, claimant VARCHAR(255) NOT NULL, status VARCHAR(16) NOT NULL, waiting BOOLEAN DEFAULT NULL, proof CLOB DEFAULT NULL, reason CLOB DEFAULT NULL, asked_at DATETIME NOT NULL, decided_at DATETIME DEFAULT NULL, PRIMARY KEY (id));
CREATE UNIQUE INDEX phil_directory_claim_person ON phil_directory_claim (listing_id, claimant, waiting);
CREATE INDEX phil_directory_claim_claimant ON phil_directory_claim (claimant);
CREATE INDEX phil_directory_claim_waiting ON phil_directory_claim (status, asked_at);
CREATE INDEX phil_directory_claim_decided ON phil_directory_claim (decided_at);
```

Les fiches existantes sont ouvertes, gardent qui les trouve, et ce que le site montre ne change pas. Seule une fiche
écrite après la mise à niveau n'est pas listée, sauf si son genre a [`listed:
true`](configuration.md#ce-quun-genre-ajoute). Leur `created_at` reste vide : rien ne dit quand elles ont été rédigées.

La page d'une fiche ne montre toujours ni son adresse ni les moyens de la joindre : un genre les montre avec
[`contact_details`](configuration.md#ce-quun-genre-ajoute). Une application qui remplace `show.html.twig` ou
`form.html.twig` compare les siens aux nouveaux.

## Sécurité

Le bundle lit les services `security.token_storage` et `security.authorization_checker`, que fournit SecurityBundle.
L'utilisateur est l'identifiant du jeton — `getUserIdentifier()` —, et un administrateur est un utilisateur à qui le
rôle `admin_role` est accordé, par la hiérarchie des rôles lorsqu'il y en a une. Une personne non connectée lit les
fiches publiées, et rien d'autre.
