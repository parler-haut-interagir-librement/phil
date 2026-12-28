<!-- phil-dev source-sha256=c70afec60405eeb64a142120fedbb0e2cd5b639178780b8ef3d2ffdea7a9bab1 -->
# Installation

```sh
composer require phil/bookmarks-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\BookmarksBundle\PhilBookmarksBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec l'extension sodium, Symfony 8.2 ou une version plus récente
et Doctrine ORM 3.8 ou une version plus récente.

## Les tables

Avec DoctrineBundle, le bundle ajoute le mapping de ses entités, par attributs, au gestionnaire d'entités par défaut.
Deux tables portent les signets : `phil_bookmark` et `phil_bookmark_list`. Créez-les par une migration :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les signets et les listes d'`Ann` ne sont jamais ceux
d'`ann`, et la page `A` n'est jamais la page `a`. `BinaryKeysListener` donne à ces champs la collation binaire quand
l'ORM charge leurs métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_bookmark` | `member`, `target_id` |
| `phil_bookmark_list` | `member` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.3

Avant la 0.4, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `Ann` avait gardé une page, `ann` recevait ce signet,
et le changer changeait celui d'`Ann` : elle garde la page de nouveau. Un effacement fait pour l'une des deux avant la
migration a aussi enlevé les signets et les listes de l'autre, qui ne reviennent pas des tables. Une page retirée ou
renommée a aussi marqué les signets de celle dont l'identifiant diffère par la casse.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les membres avec leur longueur, pour qu'`ann`
suivi d'une espace ne lise, n'exporte ni n'efface jamais ce qui est à `ann` ; les tables gardent un seul signet d'une
page et une seule liste d'un nom pour les deux, et enregistrer le second lève la `UniqueConstraintViolationException` de
Doctrine. Si les tables contiennent déjà les deux, la migration s'arrête sur `Duplicate entry` sans perdre une ligne ;
trouvez-les avant, supprimez ceux qui ont les espaces, puis relancez-la :

```sql
SELECT target_type, BINARY target_id, RTRIM(member) FROM phil_bookmark
GROUP BY target_type, BINARY target_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT name_key, RTRIM(member) FROM phil_bookmark_list
GROUP BY name_key, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```

## Les rappels

Les rappels sont envoyés par une commande, qui demande symfony/console :

```sh
composer require symfony/console
```

Lancez-la toutes les quelques minutes, par une ligne cron ou une planification de l'application, une à la fois, comme
l'explique [Rappels et vie privée](reminders-and-privacy.md).
