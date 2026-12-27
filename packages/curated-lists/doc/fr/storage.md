<!-- phil-dev source-sha256=3418adbf466f814d0c5d6695e7278ed4cd30eaf8c3e8371038cebfb29bdc56d2 -->
# Stockage

## Le port

`Contract\CuratedListsStoreInterface` garde les listes, leurs collaborateurs et leurs entrées. Il tient lui-même les
bornes : il compte et écrit d'un seul geste, pour que deux requêtes simultanées ne fassent jamais dépasser `MAX_LISTS` à
un propriétaire, `MAX_ENTRIES` ou `MAX_COLLABORATORS` à une liste, et ne mettent jamais deux fois un élément sur une
liste. `add()`, `addEntry()` et `invite()` refusent ce qui dépasserait une borne par
`Exception\ListLimitReached` ; `addEntry()` refuse un élément déjà sur la liste par `Exception\InvalidCuratedList` ;
`update()` n'écrit que la définition et le moment de sa modification, pour qu'un membre invité entre-temps
reste.

Un magasin ne garde aucun état entre les requêtes hors de ce qu'il stocke, pour que `CuratedLists` reste sûr dans un
worker.

## En mémoire

`InMemoryCuratedListsStore` garde tout dans des tableaux, perdus avec l'objet : pour les tests, les scripts et un seul
processus.

## Sur Doctrine DBAL

`Dbal\DbalCuratedListsStore` garde les listes dans quatre tables d'une connexion Doctrine DBAL. Il fonctionne sur
SQLite, MySQL et PostgreSQL, et il est testé sur SQLite, MySQL 8.4 et PostgreSQL 17. `doctrine/dbal` est suggéré, pas
exigé : une application qui garde ses listes en base l'installe.

| Table | Colonnes | Clé et index |
|---|---|---|
| `phil_curated_list` | `id`, `owner_id`, `title`, `description`, `access`, `ranked`, `created_at`, `updated_at` (en UTC) | Clé primaire sur `id` ; index sur `owner_id` et `created_at` |
| `phil_curated_list_collaborator` | `list_id`, `member_id`, `position`, `invited_at` | Clé primaire sur `list_id` et `member_id` ; index sur `member_id` |
| `phil_curated_list_entry` | `id`, `list_id`, `item_type`, `item_id`, `note`, `added_by`, `added_at`, `updated_at`, `position`, `note_by` | Clé primaire sur `id` ; clé unique sur `list_id`, `item_type` et `item_id` ; index sur `list_id` et `position`, sur `item_type` et `item_id`, et sur `added_by` |
| `phil_curated_list_owner` | `owner_id` | Clé primaire sur `owner_id` |

`invited_at` dit quand un membre qui n'a pas répondu a été invité ; elle est nulle pour un collaborateur.

Les identifiants se comparent octet par octet : sur MySQL, dont la collation par défaut ignore la casse, les
identifiants de liste et d'entrée et les types d'élément prennent la collation `ascii_bin`, les membres et les
identifiants d'élément `utf8mb4_bin`.

Le magasin ajoute ses tables à un schéma qui ne les a pas, sous le nom qu'on lui donne — `phil_curated_list` par
défaut, les autres prenant ce nom suivi de `_collaborator`, `_entry` et `_owner` :

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;

$store = new DbalCuratedListsStore($connection);
$schema = $store->configureSchema(Schema::editor()->create());
```

Une migration de Doctrine Migrations l'appelle sur le schéma qu'elle reçoit ; une application sur l'ORM l'appelle
depuis un écouteur de `postGenerateSchema`, pour que `doctrine:schema:update` et `make:migration` voient les tables. Un
nom de table est vérifié avant d'atteindre le SQL : jusqu'à 40 lettres minuscules, chiffres ou `_`, sans chiffre en
tête, ce qui laisse la place des suffixes dans les 63 octets de PostgreSQL.

### Monter depuis la 0.2

La version 0.3 ajoute une colonne qui peut être nulle, `invited_at`, à la table des collaborateurs : un membre tient une
liste une fois qu'il a accepté l'invitation. `configureSchema()` l'ajoute à une table qui ne l'a pas ; une migration
écrite comme ci-dessus, ou générée par `make:migration` avec l'ORM, l'apporte donc. Lancez la migration avant que le
nouveau code ne serve des requêtes : il lit la colonne à chaque page.

Les lignes écrites avant gardent une `invited_at` nulle : les collaborateurs d'aujourd'hui le restent, et peuvent partir.

### Monter depuis la 0.1

La version 0.2 ajoute une colonne qui peut être nulle, `note_by`, à la table des entrées : qui a écrit la note.
`configureSchema()` l'ajoute à une table qui ne l'a pas ; une migration écrite comme ci-dessus, ou générée par
`make:migration` avec l'ORM, l'apporte donc. Lancez la migration avant que le nouveau code ne serve des requêtes.

Les lignes écrites avant gardent un auteur nul. Une entrée jamais modifiée depuis son ajout a la note de qui l'a ajoutée ;
une entrée modifiée a pu voir sa note réécrite par n'importe qui : son auteur est inconnu, et `exportOf()` omet cette
note des contributions jusqu'à ce que quelqu'un l'écrive de nouveau.

### Les bornes sous des requêtes simultanées

Les entrées et les invitations sont ajoutées, et une invitation acceptée, sous un verrou de la ligne de la liste
(`SELECT … FOR UPDATE`), puis comptées, et l'élément cherché, par des requêtes à part : une seconde requête qui ajoute à
la même liste attend la fin de la première, et voit ce qu'elle a écrit. Les listes d'un propriétaire sont créées sous un
verrou de sa ligne dans `phil_curated_list_owner`, écrite la première fois qu'il crée une liste, pour que ses premières
listes s'attendent aussi. Supprimer et réordonner une liste prennent d'abord le même verrou ; réordonner garde en
dernier une entrée ajoutée entre-temps. SQLite n'a pas de verrou de ligne : la première écriture d'une transaction
verrouille toute la base, et un second écrivain attend ou échoue avec une erreur d'occupation.

Les comptes sont lus par des requêtes à part parce que la requête de PostgreSQL qui attend un verrou lit les lignes du
moment où elle a commencé, et que MySQL lit l'instantané d'une transaction à partir de sa première lecture simple.
Appelé dans une transaction qui a déjà lu, sous le REPEATABLE READ de MySQL, un compte peut manquer ce qu'une autre
requête a écrit entre-temps : appelez le magasin hors d'une telle transaction, ou sous READ COMMITTED. La clé unique sur
la liste et l'élément refuse un élément en double quelle que soit l'isolation.

Une ligne que le magasin n'a pas écrite — une colonne du mauvais type, un accès inconnu — est refusée par
`UnexpectedValueException` plutôt que lue comme autre chose.
