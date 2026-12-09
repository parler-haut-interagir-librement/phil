# Storage

## The port

`Contract\CuratedListsStoreInterface` keeps the lists, their collaborators and their entries. It holds the bounds
itself: it counts and writes as one step, so that two requests at once never take an owner past `MAX_LISTS`, a list past
`MAX_ENTRIES` or `MAX_COLLABORATORS`, and never put an item twice on a list. `add()`, `addEntry()` and
`addCollaborator()` refuse what would pass a bound with `Exception\ListLimitReached`; `addEntry()` refuses an item on
the list already with `Exception\InvalidCuratedList`; `update()` writes only the definition and the moment it changed,
so that a collaborator added meanwhile stays.

A store keeps no state between requests other than what it stores, so that `CuratedLists` stays safe in a worker.

## In memory

`InMemoryCuratedListsStore` keeps everything in arrays, lost with the object: for tests, scripts and a single process.

## On Doctrine DBAL

`Dbal\DbalCuratedListsStore` keeps the lists in four tables of a Doctrine DBAL connection. It runs on SQLite, MySQL and
PostgreSQL, and is tested on SQLite, MySQL 8.4 and PostgreSQL 17. `doctrine/dbal` is suggested, not required: an
application that keeps its lists in a database installs it.

| Table | Columns | Key and indexes |
|---|---|---|
| `phil_curated_list` | `id`, `owner_id`, `title`, `description`, `access`, `ranked`, `created_at`, `updated_at` (in UTC) | Primary key on `id`; index on `owner_id` and `created_at` |
| `phil_curated_list_collaborator` | `list_id`, `member_id`, `position` | Primary key on `list_id` and `member_id`; index on `member_id` |
| `phil_curated_list_entry` | `id`, `list_id`, `item_type`, `item_id`, `note`, `added_by`, `added_at`, `updated_at`, `position` | Primary key on `id`; unique key on `list_id`, `item_type` and `item_id`; indexes on `list_id` and `position`, on `item_type` and `item_id`, and on `added_by` |
| `phil_curated_list_owner` | `owner_id` | Primary key on `owner_id` |

Identifiers are compared byte for byte: on MySQL, whose default collation is blind to case, list and entry identifiers
and item types take the `ascii_bin` collation, members and item identifiers `utf8mb4_bin`.

The store adds its tables to a schema that lacks them, under the name it was given — `phil_curated_list` by default,
the others taking its name followed by `_collaborator`, `_entry` and `_owner`:

```php
use Doctrine\DBAL\Schema\Schema;
use Phil\CuratedLists\Dbal\DbalCuratedListsStore;

$store = new DbalCuratedListsStore($connection);
$schema = $store->configureSchema(Schema::editor()->create());
```

A Doctrine Migrations migration calls it on the schema it is given; an application on the ORM calls it from a
`postGenerateSchema` listener, so that `doctrine:schema:update` and `make:migration` see the tables. A table name is
checked before it reaches SQL: up to 40 lowercase letters, digits or `_`, not starting with a digit, which leaves room
for the suffixes within PostgreSQL's 63 bytes.

### The bounds under concurrent requests

Entries and collaborators are added under a lock of the list's row (`SELECT … FOR UPDATE`), then counted, and the item
looked for, by statements of their own: a second request adding to the same list waits for the first to end, and sees
what it wrote. The lists of an owner are made under a lock of the owner's row in `phil_curated_list_owner`, written the
first time they make a list, so that their first lists wait for one another too. Deleting and reordering a list take
the same lock first; a reorder keeps an entry added meanwhile last. SQLite has no row lock: the first write of a
transaction locks the whole database, and a second writer waits or fails with a busy error.

The counts are read by statements of their own because PostgreSQL's statement that waits for a lock reads the rows of
when it started, and MySQL reads a transaction's snapshot from its first plain read on. Called inside a transaction that
has read already, under MySQL's REPEATABLE READ, a count may miss what another request wrote meanwhile: call the store
outside such a transaction, or under READ COMMITTED. The unique key on the list and the item refuses an item twice
whatever the isolation.

A row the store did not write — a column of the wrong type, an unknown access — is refused with
`UnexpectedValueException` rather than read as something else.
