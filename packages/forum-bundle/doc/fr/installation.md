<!-- phil-dev source-sha256=86f4e3364434ef562c80b49be03307b03e720881d2a66d51508c64e4876b4fa8 -->
# Installation

```sh
composer require phil/forum-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\ForumBundle\PhilForumBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente avec mbstring, Symfony 8.2 ou une version plus récente et Doctrine
ORM 3.8 ou une version plus récente. Il installe `phil/ranking`, `phil/url`, `symfony/clock`, `symfony/config`,
`symfony/dependency-injection` et `symfony/uid`.

## Paquets facultatifs

Chaque partie est câblée quand la configuration la nomme ou que son paquet est installé, et laissée de côté sinon :

| Paquet | Ce qu'il apporte | Configuration |
|---|---|---|
| `phil/trust-levels` | Les nouveaux comptes sont les membres dont le niveau n'ouvre pas un privilège | `newcomers.trust_levels` |
| `phil/user-blocks` | Un membre qui en bloque un autre ne reçoit aucune réponse de lui | `user_blocks` |
| `phil/moderation-bundle` | Les signalements sur les fils et les réponses vont à sa file d'attente ; ses décisions les masquent, les montrent ou les suppriment | `moderation: true` |
| `phil/privacy-bundle` | Les demandes d'effacement et d'accès atteignent ce qu'un membre a écrit, anciens textes compris | `privacy: true` |
| `symfony/console` | La commande `phil:forum:maintain` | aucune : l'installer suffit |

Un paquet oublié fait échouer la construction du conteneur, avec la ligne `composer require` à exécuter.

## Les tables

Avec le magasin `doctrine` par défaut, le bundle mappe ses entités sur le gestionnaire d'entités que nomme
`entity_manager` (`default`), par attributs, dans cinq tables, ainsi que les versions
de `phil/doctrine-behaviours`, où sont les anciens textes des messages :

| Table | Ce qu'elle contient |
|---|---|
| `phil_forum_forum` | Les forums : clé, parent, titre, description, étiquettes offertes, mode lent, délai d'archivage |
| `phil_forum_thread` | Les fils : forum, auteur, titre, lien, texte, étiquettes, comptes, clé Hot, états, minuterie, cible de fusion |
| `phil_forum_post` | Les réponses : fil, auteur, texte, message auquel on répond, visibilité, votes |
| `phil_forum_vote` | Une ligne par membre et par fil ou réponse voté |
| `phil_forum_read_mark` | Une ligne par membre et par fil lu |
| `phil_record_version` | Une ligne par ancien texte, partagée avec les autres paquets qui gardent des versions |

Générez la migration comme pour les entités de l'application :

```sh
bin/console doctrine:migrations:diff
bin/console doctrine:migrations:migrate
```

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les votes, les marques de lecture et les messages
d'`Ann` ne sont jamais ceux d'`ann`. `BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge
leurs métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_forum_forum` | `forum_key`, `parent_key` |
| `phil_forum_post` | `author`, `edited_by` |
| `phil_forum_read_mark` | `member` |
| `phil_forum_thread` | `forum_key`, `author`, `edited_by` |
| `phil_forum_vote` | `voter` |
| `phil_record_version` | `subject_table`, `subject_id`, `created_by`, `updated_by` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.3

`doctrine:migrations:diff` écrit la migration qui ajoute `edited_by`, `version_number` et `version_frozen` à
`phil_forum_thread` et à `phil_forum_post`, ainsi que la table `phil_record_version`, sauf si un autre paquet l'a déjà
apportée. Exécutez-la avec `doctrine:migrations:migrate` avant que le nouveau code réponde. Chaque ligne est gardée, et
le texte que porte un message devient son premier ancien texte à sa prochaine révision. Les textes que les versions
précédentes ont remplacés n'ont jamais été gardés.

### Mise à niveau depuis 0.2

Avant la 0.3, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Le serveur réécrit les tables et retient les écritures pendant ce temps : choisissez un
moment calme pour les grandes. Chaque ligne est gardée. Sur PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `ann` votait après `Ann`, rien n'était écrit pour
elle, et retirer ce vote enlevait celui d'`Ann` : chacune vote de nouveau. Une marque de lecture était partagée : les
sujets qu'`ann` a lus restent marqués pour qui les a ouverts en premier. Un effacement fait pour `Ann` avant la
migration a aussi donné les sujets et les réponses d'`ann` au remplaçant, ce que les tables ne permettent pas de
défaire.

`utf8mb4_bin` ignore les espaces à la fin d'un texte ; le bundle refuse donc l'identifiant d'un membre qui finit par une
espace : `ann` et `ann` suivi d'une espace ne sont jamais deux membres. Des lignes d'une version précédente peuvent en
contenir un : elles ne sont jamais lues, comptées ni enlevées pour `ann`, et un effacement refuse l'identifiant.
Trouvez-les avant la migration, qui s'arrête sur `Duplicate entry`, sans perdre une ligne, quand une table contient les
deux. Supprimez celles qui ont les espaces là où les deux existent, enlevez les espaces des autres, puis exécutez-la :

```sql
SELECT subject_id, RTRIM(voter) FROM phil_forum_vote
GROUP BY subject_id, BINARY RTRIM(voter), RTRIM(voter) HAVING COUNT(*) > 1;
SELECT thread_id, RTRIM(member) FROM phil_forum_read_mark
GROUP BY thread_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```

## La maintenance

Les minuteries, l'archivage après inactivité, le rafraîchissement des clés Hot et le vidage des fils fusionnés se font
quand la maintenance s'exécute. Lancez-la toutes les quelques minutes, depuis une ligne cron ou un horaire de
l'application :

```sh
bin/console phil:forum:maintain
```

Chaque partie traite 500 fils par exécution par défaut, au plus 1 000 avec `--limit` ;
[Utiliser les forums](forums.md#maintenance) décrit chaque partie.
