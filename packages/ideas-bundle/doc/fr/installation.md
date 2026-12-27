<!-- phil-dev source-sha256=7f9fe96373a870d743799f93cab930731ec6d7223525e96cab54d17882c4dbe9 -->
# Installation

```sh
composer require phil/ideas-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\IdeasBundle\PhilIdeasBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente avec mbstring, Symfony 8.2 ou une version plus récente et
Doctrine ORM 3.8 ou une version plus récente. Il installe `phil/ranking`, `symfony/clock`, `symfony/config`,
`symfony/dependency-injection` et `symfony/uid`.

## Paquets facultatifs

| Paquet | Ce qu'il apporte | Configuration |
|---|---|---|
| `phil/poll-bundle` | Les consultations : un choix parmi des idées par un sondage | `consultations.enabled: true` |
| `symfony/console` | La commande `phil:ideas:maintain` | aucune : l'installer suffit |

Des consultations activées sans phil/poll-bundle, et sans service de l'application sous `consultations.service`, font
échouer la construction du conteneur avec la ligne `composer require` à lancer.

## Les tables

Avec le magasin `doctrine` par défaut, le bundle mappe ses entités sur le gestionnaire d'entités nommé par
`entity_manager` (`default`), à partir d'attributs, dans quatre tables :

| Table | Ce qu'elle garde |
|---|---|
| `phil_ideas_idea` | Les idées : tableau, auteur, titre, texte, statut, nombre d'appuis, réponse, seuil, cible de fusion, clé Hot |
| `phil_ideas_support` | Une ligne par membre et par idée appuyée, avec son tableau et s'il compte dans le budget |
| `phil_ideas_update` | L'historique de chaque idée : les changements de statut avec leur raison, et les réponses |
| `phil_ideas_consultation` | Les consultations : tableau, sondage, question, idées, type de bulletin, clôture, résultat |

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

**Les clés se comparent octet par octet**, comme PHP les compare : les appuis et les idées d'`Ann` ne sont jamais ceux
d'`ann`. `BinaryKeysListener` donne à ces champs la collation binaire quand l'ORM charge leurs métadonnées sur MySQL ou
MariaDB ; le mappage lui-même reste le même sur toutes les plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_ideas_consultation` | `board`, `opened_by`, `closed_by` |
| `phil_ideas_idea` | `board`, `author`, `responded_by` |
| `phil_ideas_support` | `member`, `board` |
| `phil_ideas_update` | `author` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.3

Avant la 0.4, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Le serveur réécrit les tables et retient les écritures pendant ce temps : choisissez un
moment calme pour les grandes. Chaque ligne est gardée. Sur PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `ann` appuyait une idée après `Ann`, rien n'était
écrit pour elle, et retirer cet appui enlevait celui d'`Ann` : chacune l'appuie de nouveau. Le budget d'appuis comptait
les deux. Un effacement fait pour `Ann` avant la migration a aussi donné les idées d'`ann` au remplaçant et enlevé ses
appuis, ce que les tables ne permettent pas de défaire.

`utf8mb4_bin` ignore les espaces à la fin d'un texte ; le bundle refuse donc l'identifiant d'un membre qui finit par une
espace : `ann` et `ann` suivi d'une espace ne sont jamais deux membres. Des lignes d'une version précédente peuvent en
contenir un : elles ne sont jamais lues, comptées ni enlevées pour `ann`, et un effacement refuse l'identifiant.
Trouvez-les avant la migration, qui s'arrête sur `Duplicate entry`, sans perdre une ligne, quand une table contient les
deux. Supprimez celles qui ont les espaces là où les deux existent, enlevez les espaces des autres, puis exécutez-la :

```sql
SELECT idea_id, RTRIM(member) FROM phil_ideas_support
GROUP BY idea_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```

## La maintenance

La clé Hot d'une idée est gardée, si bien qu'un tableau trie en SQL ; elle décroît avec le temps, et la maintenance la
recalcule jusqu'à ce qu'elle se stabilise. Les consultations qui ont un instant de clôture se ferment quand la
maintenance passe après lui. Lancez-la toutes les quelques minutes, par une ligne de *cron* ou un horaire de
l'application :

```sh
bin/console phil:ideas:maintain
```

Elle rafraîchit 500 clés par passage par défaut, au plus 1 000 avec `--limit`, et ferme jusqu'à 100 consultations ;
`--keys` et `--consultations` ne lancent qu'une partie.
