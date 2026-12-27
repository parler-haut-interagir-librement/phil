<!-- phil-dev source-sha256=03c2848bc3e7f30004becefe261e53734e898966e7525d17133f76ec5e996e84 -->
# Installation

```sh
composer require phil/wiki-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\WikiBundle\PhilWikiBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente et Doctrine ORM 3.8 ou
une version plus récente.

## Les tables

Avec DoctrineBundle, le bundle ajoute le mapping de ses entités, par attributs, au gestionnaire d'entités par défaut.
Cinq tables portent le wiki : `phil_wiki_page`, `phil_wiki_revision`, `phil_wiki_link`, `phil_wiki_redirect` et
`phil_wiki_category`. Créez-les par une migration :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les révisions d'`Ann` ne sont jamais celles d'`ann`,
les pages du wiki `Club` ne sont jamais celles de `club`, et une page se classe à la fois sous `Été` et `Ete`.
`BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ;
le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_wiki_category` | `category_key`, `wiki` |
| `phil_wiki_link` | `wiki` |
| `phil_wiki_page` | `wiki` |
| `phil_wiki_redirect` | `wiki` |
| `phil_wiki_revision` | `author` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.4

Avant la 0.5, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand le wiki `Club` avait une page, `club` ne pouvait pas
en avoir une du même slug, et chacun listait les pages de l'autre : rien n'a été écrit dans le mauvais wiki, et les
listes sont justes après la migration. Un effacement fait pour `Ann` avant elle a aussi donné les révisions d'`ann` au
remplaçant, ce que les tables ne permettent pas de défaire.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les auteurs avec leur longueur, pour qu'un
effacement demandé pour `ann` suivi d'une espace ne prenne jamais les révisions d'`ann`. Le nom d'un wiki et une
catégorie ne finissent jamais par une espace : la migration ne trouve aucun doublon qui l'arrête.

## Modification à plusieurs

Pour laisser plusieurs personnes modifier une page à la fois, installez `phil/edit-lock-bundle` et activez le magasin
de blocs, comme l'explique [Modification à plusieurs](collaborative-editing.md) :

```sh
composer require phil/edit-lock-bundle
```
