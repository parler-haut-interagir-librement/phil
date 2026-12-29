<!-- phil-dev source-sha256=0aa859fa6f430a8737c35ec9f430a419cb8dfa088bdbe84187ed967b26447ce5 -->
# Stockage

Un `UsageStore` garde les compteurs : un par sujet, compteur et début de compteur (une période, ou un compartiment
d'une fenêtre glissante), avec le moment où il cesse de compter dans toute fenêtre. Un stockage fait trois promesses :
une incrémentation sous un plafond est atomique, et deux incrémentations au même moment sont donc toutes deux comptées
ou l'une est refusée, jamais perdue ; une clé notée une fois n'est jamais comptée deux fois ; une incrémentation
refusée ne laisse derrière elle ni sa quantité ni sa clé. Un remboursement rend au plus ce que sa clé a compté, peu
importe combien de fois on le demande.

## En mémoire

`InMemoryUsageStore` garde les compteurs dans un tableau, pour les tests et pour un seul processus : une commande, un
*worker* qui compte ce qu'il fait en une exécution. Ils disparaissent avec l'objet.

## Dans une base de données

`Dbal\DbalUsageStore` les garde dans deux tables d'une connexion Doctrine DBAL, sur PostgreSQL, MySQL, MariaDB ou
SQLite ; toute autre plateforme est refusée à la première incrémentation.

| Table | Clé | Colonnes |
|---|---|---|
| `phil_usage_counter` | `subject`, `meter`, `starts_at` | `used`, `expires_at` (indexée) |
| `phil_usage_key` | `subject`, `meter`, `idempotency_key` | `starts_at`, `amount`, `refunded`, `expires_at` (indexée) |

Les instants sont des horodatages Unix dans des colonnes `BIGINT` : aucun fuseau horaire n'est stocké, et les
comparaisons sont des comparaisons d'entiers. Les noms sont les deuxième et troisième arguments du constructeur :
jusqu'à 63 lettres minuscules, chiffres ou `_`, sans commencer par un chiffre.

**Une incrémentation est une transaction** : la ligne de la clé est insérée si elle n'est pas là, puis la ligne du
compteur à zéro si elle n'est pas là (`ON CONFLICT DO NOTHING` sur PostgreSQL, `INSERT IGNORE` sur MySQL et MariaDB,
`INSERT OR IGNORE` sur SQLite, pour qu'un conflit n'interrompe jamais la transaction), puis une seule instruction
ajoute la quantité :

```sql
UPDATE phil_usage_counter SET used = used + ?
 WHERE subject = ? AND LENGTH(subject) = LENGTH(?) AND meter = ? AND starts_at = ? AND used + ? <= ?
```

Cette instruction est l'étape atomique : la base de données verrouille la ligne pendant qu'elle la vérifie et l'écrit,
et une seconde requête attend donc la première et voit son compte. Aucune ligne modifiée signifie un refus ; la
transaction est annulée. Une clé déjà présente signifie un doublon ; la transaction est annulée avant que rien ne soit
compté. Dans une transaction de l'application, l'incrémentation s'y imbrique et est annulée avec elle.

**Un remboursement est une transaction aussi.** La ligne de la clé, qui garde le début du compteur où elle est allée, la
quantité qu'elle a comptée et ce qui en a été rendu, est lue et verrouillée : `SELECT … FOR UPDATE` sur PostgreSQL,
MySQL et MariaDB ; SQLite n'a qu'un seul écrivain et prend le verrou de la base à la première écriture. Ce qui reste à
rendre est calculé à partir de cette ligne, puis le compteur baisse de cette quantité là où il en contient encore autant,
et le `refunded` de la clé monte d'autant. Un second remboursement de la même clé attend le premier et ne trouve plus
rien à rendre ; rien à rendre, ou un compteur déjà purgé, annule la transaction. Dans une transaction de l'application,
le remboursement s'y imbrique.

**Les fenêtres glissantes** retirent de la limite ce que contiennent les compartiments précédents avant la mise à jour
conditionnelle du compartiment courant. Les compartiments précédents ne changent plus : la vérification reste donc
exacte, sauf pour deux requêtes qui chevauchent une frontière de compartiment dans le même instant. La fenêtre peut
alors dépasser sa limite de la quantité de l'une d'elles.

## Créer les tables

`configureSchema()` ajoute les deux tables à un schéma qui ne les a pas. Avec l'ORM, `Dbal\UsageSchemaListener` le
fait sur l'événement `postGenerateSchema` pour la connexion du stockage, pour que `doctrine:migrations:diff` écrive la
migration et que `doctrine:schema:validate` garde les tables :

```php
$store = new DbalUsageStore($connection);
$eventManager->addEventListener('postGenerateSchema', new UsageSchemaListener($connection, $store));
```

Sans l'ORM, une migration appelle `$store->configureSchema($schema)` sur le schéma qu'elle construit.

### Collation des clés

**Les sujets, les compteurs et les clés se comparent octet par octet**, comme PHP les compare : ce qu'`ann` utilise
n'est jamais compté pour `Ann`.

| Table | Colonnes en `utf8mb4_bin` sur MySQL et MariaDB |
|---|---|
| `phil_usage_counter` | `subject`, `meter` |
| `phil_usage_key` | `subject`, `meter`, `idempotency_key` |

Sur MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin` : la collation
par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents. PostgreSQL et SQLite comparent déjà les
octets : leurs colonnes gardent la valeur par défaut.

`utf8mb4_bin` ignore les espaces à la fin d'un texte. Le stockage compare aussi les longueurs : un sujet ou une clé qui
ne diffère d'un autre que par ces espaces n'est jamais compté pour lui ni pris pour son doublon, et `consume()` et
`record()` lèvent `InvalidUsage` pour le second des deux.

### Mise à niveau depuis 0.1

Avant la 0.2, les tables que `doctrine:migrations:diff` créait sur MySQL et MariaDB gardaient la collation par défaut de
la connexion : les clés ignoraient la casse et les accents. `doctrine:migrations:diff` écrit maintenant la migration qui
amène les colonnes ci-dessus à `utf8mb4_bin` ; exécutez-la avec `doctrine:migrations:migrate`. Elle a été essayée sur
MySQL 8.4 et MariaDB 11.8. MySQL réécrit les tables et retient les écritures pendant ce temps : choisissez un moment
calme pour les grandes. Chaque ligne est gardée. Sur PostgreSQL et SQLite, le diff n'a rien à écrire.

Sans l'ORM, amenez chaque table à ses nouvelles colonnes dans une migration de l'application :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\UsageMeter\Dbal\DbalUsageStore;

$manager = $connection->createSchemaManager();
$tables = new DbalUsageStore($connection)->configureSchema(Schema::editor()->create())->getTables();

foreach ($tables as $table) {
    $name = $table->getObjectName()->getUnqualifiedName()->getValue();
    $current = $manager->introspectTableByUnquotedName($name);
    $manager->alterTable($manager->createComparator()->compareTables($current, $table));
}
```

**Ce que la collation avait déjà confondu reste à réparer.** Les utilisations d'`ann` allaient au compteur d'`Ann`, le
premier des deux à avoir été compté, et un seul quota servait aux deux ; une utilisation d'`ann` sous une clé
d'idempotence qu'`Ann` avait employée était prise pour un doublon, et non comptée. Les tables ne gardent rien du second
sujet : cherchez parmi les sujets de l'application, comme ses comptes, ceux qui ne diffèrent que par la casse ou les
accents. Après la migration, le second commence la fenêtre courante à zéro, et le premier garde les utilisations des
deux jusqu'à la fin de la fenêtre : rendez avec `refund()` ce qui a été compté sous une clé, ou laissez la fenêtre se
terminer.

Si les tables contiennent déjà deux sujets ou deux clés qui ne diffèrent que par des espaces finales, la migration
s'arrête sur `Duplicate entry` sans perdre une ligne de la table ; trouvez-les avant, supprimez celles qui ont les
espaces, puis relancez-la :

```sql
SELECT RTRIM(subject), meter, starts_at FROM phil_usage_counter
GROUP BY BINARY RTRIM(subject), RTRIM(subject), meter, starts_at HAVING COUNT(*) > 1;

SELECT RTRIM(subject), meter, RTRIM(idempotency_key) FROM phil_usage_key
GROUP BY BINARY RTRIM(subject), RTRIM(subject), meter, BINARY RTRIM(idempotency_key), RTRIM(idempotency_key)
HAVING COUNT(*) > 1;
```

## La purge

`UsageMeter::purge()`, ou le `purge($now)` du stockage, oublie les compteurs, et leurs clés, qui ont cessé de compter :
la fin d'une période, ou la fin de la fenêtre d'un compartiment. Il retourne le nombre de lignes retirées. Rien ne
casse sans elle, mais les tables grossissent d'une ligne par sujet, compteur et période ; une tâche quotidienne les
garde petites.

## Effacer un sujet

Les lignes nomment leur sujet, souvent le compte d'une personne. Deux appels les effacent, clés comprises, pour tous les
compteurs ou pour celui que nomme un second argument ; chacun retourne le nombre de lignes retirées :

```php
$meter->forget('account-1');        // everything: the account is closed
$meter->forgetEnded('account-1');   // what no longer counts: the account may stay open
```

`forget()` laisse au sujet un quota entier, qu'une personne pourrait obtenir par une demande d'effacement si son compte
reste ouvert : appelez-le quand le compte ne peut plus rien compter. Sinon, `forgetEnded()` garde les compteurs des
fenêtres en cours ; ils nomment le sujet jusqu'à la fin de ces fenêtres, puis la purge quotidienne les retire.
