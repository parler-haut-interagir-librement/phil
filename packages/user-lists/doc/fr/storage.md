<!-- phil-dev source-sha256=1680ede92499f6d8c69084cd3f2ef5d8a2457c5a24c8a40ef446c062641fd554 -->
# Stockage

## Le port

`Contract\UserListsStoreInterface` garde les listes et leurs membres. Il tient lui-même les bornes : il compte et écrit
d'un seul geste, pour que deux requêtes simultanées ne fassent jamais dépasser `MAX_LISTS` à un propriétaire ni
`MAX_MEMBERS` à une liste. `add()` refuse une nouvelle liste au-delà de la borne du propriétaire, et `addMembers()` un
lot qui ferait dépasser la sienne à la liste, l'un et l'autre par `Exception\ListLimitReached` ; `addMembers()` ne met
que les membres qui ne sont pas encore sur la liste, et les rend, pour que le service n'annonce que ceux-là.

Un magasin ne garde aucun état entre les requêtes hors de ce qu'il stocke, pour que `UserLists` reste sûr dans un
worker.

## En mémoire

`InMemoryUserListsStore` garde tout dans des tableaux, perdus avec l'objet : pour les tests, les scripts et un seul
processus.

## Sur Doctrine DBAL

`Dbal\DbalUserListsStore` garde les listes dans trois tables d'une connexion Doctrine DBAL. Il fonctionne sur SQLite,
MySQL et PostgreSQL, et il est testé sur SQLite, MySQL 8.4 et PostgreSQL 17. `doctrine/dbal` est suggéré, pas exigé :
une application qui garde ses listes en base l'installe.

| Table | Colonnes | Clé et index |
|---|---|---|
| `phil_user_list` | `id`, `owner_id`, `title`, `description`, `visibility`, `is_exclusive`, `replies_policy`, `created_at`, `updated_at` (en UTC) | Clé primaire sur `id` ; index sur `owner_id` et `created_at` |
| `phil_user_list_member` | `list_id`, `member_id`, `position` | Clé primaire sur `list_id` et `member_id` ; index sur `member_id`, et sur `list_id` et `position` |
| `phil_user_list_owner` | `owner_id` | Clé primaire sur `owner_id` |

Les identifiants se comparent octet par octet : sur MySQL, dont la collation par défaut ignore la casse, les
identifiants de liste prennent la collation `ascii_bin` et les membres `utf8mb4_bin`, pour que `bob` et `Bob` restent
deux membres.

Le magasin ajoute ses tables à un schéma qui ne les a pas, sous le nom qu'on lui donne — `phil_user_list` par défaut,
les autres prenant ce nom suivi de `_member` et `_owner` :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\UserLists\Dbal\DbalUserListsStore;

$store = new DbalUserListsStore($connection);
$schema = $store->configureSchema(Schema::editor()->create());
```

Une migration de Doctrine Migrations l'appelle sur le schéma qu'elle reçoit ; une application sur l'ORM l'appelle
depuis un écouteur de `postGenerateSchema`, pour que `doctrine:schema:update` et `make:migration` voient les tables. Un
nom de table est vérifié avant d'atteindre le SQL : jusqu'à 40 lettres minuscules, chiffres ou `_`, sans chiffre en
tête, ce qui laisse la place des suffixes dans les 63 octets de PostgreSQL.

### Les bornes sous des requêtes simultanées

Les membres d'une liste y sont mis sous un verrou de la ligne de la liste (`SELECT … FOR UPDATE`), puis comptés par une
requête à part : une seconde requête qui ajoute à la même liste attend la fin de la première, et compte ce qu'elle a
écrit. Les listes d'un propriétaire sont créées sous un verrou de sa ligne dans `phil_user_list_owner`, écrite la
première fois qu'il crée une liste, pour que ses premières listes s'attendent aussi ; verrouiller ses listes laisserait
celles-là libres sur PostgreSQL, qui n'a encore aucune ligne à verrouiller. Supprimer une liste prend d'abord le même
verrou, pour que les deux attendent dans le même ordre. SQLite n'a pas de verrou de ligne : la première écriture d'une
transaction verrouille toute la base, et un second écrivain attend ou échoue avec une erreur d'occupation.

Le compte est lu par une requête à part parce que la requête de PostgreSQL qui attend un verrou lit les lignes du moment
où elle a commencé, et que MySQL lit l'instantané d'une transaction à partir de sa première lecture simple. Appelé dans
une transaction qui a déjà lu, sous le REPEATABLE READ de MySQL, le compte peut manquer ce qu'une autre requête a écrit
entre-temps : appelez le magasin hors d'une telle transaction, ou sous READ COMMITTED.

Une ligne que le magasin n'a pas écrite — une colonne du mauvais type, une visibilité inconnue — est refusée par
`UnexpectedValueException` plutôt que lue comme autre chose.
