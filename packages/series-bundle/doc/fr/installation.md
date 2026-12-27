<!-- phil-dev source-sha256=1f9b4b3ba36b034a1ac9aa74d9a86af86ea0be0e00fa2497d85b6488193f3b62 -->
# Installation

```sh
composer require phil/series-bundle
```

Puis enregistrez le bundle dans `config/bundles.php` :

```php
Phil\SeriesBundle\PhilSeriesBundle::class => ['all' => true],
```

Le paquet demande PHP 8.5 ou une version plus récente, Symfony 8.2 ou une version plus récente et Doctrine ORM 3.8 ou
une version plus récente.

## Les tables

Avec DoctrineBundle, le bundle ajoute l'association de ses entités, par attributs, au gestionnaire d'entités par défaut.
Cinq tables tiennent les séries : `phil_series`, `phil_series_season`, `phil_series_entry`, `phil_series_reading` et
`phil_series_start`. Créez-les par une migration :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

Un autre gestionnaire d'entités se nomme par l'option `entity_manager`, comme le montre
[Configuration](configuration.md).

Chaque instant est associé au type `datetime_utc_immutable`, et les requêtes qui comparent des instants passent le même
type : un serveur web, une commande console et un worker Messenger dans des fuseaux différents lisent le même instant.
Le type SQL est celui de `datetime_immutable`. Un instant relu est en UTC ; affichez-le dans le fuseau du lecteur, comme
le fait le filtre `date` de Twig.

### Collation des clés

**Les clés se comparent octet par octet**, comme PHP les compare : les lectures et les débuts d'`Ann` ne sont jamais
ceux d'`ann`, et l'article `A` n'est jamais l'article `a`. `BinaryKeysListener` donne à ces champs la collation binaire
quand l'ORM charge leurs métadonnées sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les
plateformes.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_series_entry` | `target_id` |
| `phil_series_reading` | `member`, `target_id` |
| `phil_series_start` | `member` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

### Mise à niveau depuis 0.2

Avant la 0.3, ces colonnes gardaient la collation par défaut de la connexion sur MySQL et MariaDB.
`doctrine:migrations:diff` écrit la migration qui les amène à `utf8mb4_bin` ; exécutez-la avec
`doctrine:migrations:migrate`. Elle a été essayée sur MySQL 8.4 et MariaDB 11.8. Le serveur réécrit les tables et
retient les écritures pendant ce temps : choisissez un moment calme pour les grandes. Chaque ligne est gardée. Sur
PostgreSQL et SQLite, le diff n'a rien à écrire.

**Ce que la collation avait déjà confondu reste à réparer.** Quand `Ann` avait lu un article ou commencé une série,
`ann` passait pour elle, et rien n'était écrit pour `ann` : sa progression repart après la migration. Un effacement fait
pour l'une des deux avant la migration a aussi enlevé les lectures et les débuts de l'autre, qui ne reviennent pas des
tables.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le bundle compare les membres avec leur longueur, pour qu'`ann`
suivi d'une espace ne lise, n'exporte ni n'efface jamais ce qui est à `ann` ; les tables gardent une seule lecture d'un
article et un seul début d'une série pour les deux, et enregistrer le second lève la
`UniqueConstraintViolationException` de Doctrine. Si les tables contiennent déjà les deux, la migration s'arrête sur
`Duplicate entry` sans perdre une ligne ; trouvez-les avant, supprimez ceux qui ont les espaces, puis relancez-la :

```sql
SELECT series_id, RTRIM(member) FROM phil_series_start
GROUP BY series_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
SELECT target_type, BINARY target_id, RTRIM(member) FROM phil_series_reading
GROUP BY target_type, BINARY target_id, BINARY RTRIM(member), RTRIM(member) HAVING COUNT(*) > 1;
```
